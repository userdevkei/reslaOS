<?php

namespace App\Services\Parties;

use App\Integrations\Support\Phone;
use App\Models\Party;
use App\Models\PartyContact;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * FND-02 duplicate detection. Scores candidates by KRA PIN, phone, email (on the party or any of its contacts),
 * exact normalised name and fuzzy name similarity (config/parties.php → match).
 */
class PartyMatcher
{
    public static function phone(?string $phone): ?string
    {
        return Phone::normalize($phone) ?? (($d = preg_replace('/\D+/', '', (string) $phone)) !== '' && strlen($d) >= 7 ? $d : null);
    }

    public static function email(?string $email): ?string
    {
        $e = Str::lower(trim((string) $email));

        return $e !== '' ? $e : null;
    }

    public static function pin(?string $pin): ?string
    {
        $p = strtoupper(preg_replace('/\s+/', '', (string) $pin));

        return $p !== '' ? $p : null;
    }

    /** "Isuzu East Africa Ltd." → "isuzu east africa" (legal suffixes and punctuation ignored). */
    public static function nameKey(?string $name): string
    {
        $s = Str::lower(Str::ascii((string) $name));
        $s = str_replace('&', ' and ', $s);
        $s = preg_replace('/[^a-z0-9 ]+/', ' ', $s);
        $noise = config('parties.name_noise', []);
        $words = array_values(array_filter(explode(' ', $s), fn ($w) => $w !== '' && ! in_array($w, $noise, true)));

        return mb_substr(implode(' ', $words) ?: trim($s), 0, 190);
    }

    /**
     * Possible duplicates of the given details.
     * @param array{display_name?:?string, legal_name?:?string, kra_pin?:?string, phone?:?string, email?:?string, contacts?:array} $data
     * @return Collection<int, array{party: Party, score: int, reasons: string[]}>
     */
    public function candidates(array $data, ?string $exceptId = null): Collection
    {
        $cfg    = config('parties.match');
        $scores = $cfg['scores'];
        $pin    = self::pin($data['kra_pin'] ?? null);
        $phones = collect([$data['phone'] ?? null, ...collect($data['contacts'] ?? [])->pluck('phone')->all()])->map(fn ($p) => self::phone($p))->filter()->unique()->values();
        $emails = collect([$data['email'] ?? null, ...collect($data['contacts'] ?? [])->pluck('email')->all()])->map(fn ($e) => self::email($e))->filter()->unique()->values();
        $keys   = collect([$data['display_name'] ?? null, $data['legal_name'] ?? null])->map(fn ($n) => self::nameKey($n))->filter()->unique()->values();

        /** @var array<string, array{score:int, reasons:array}> $hits */
        $hits = [];
        $add  = function (iterable $ids, int $score, string $reason) use (&$hits, $exceptId) {
            foreach ($ids as $id) {
                if ($id === $exceptId) {
                    continue;
                }
                $hits[$id] ??= ['score' => 0, 'reasons' => []];
                if (! in_array($reason, $hits[$id]['reasons'], true)) {
                    $hits[$id]['score'] += $score;
                    $hits[$id]['reasons'][] = $reason;
                }
            }
        };

        $live = fn () => Party::query()->where('status', '!=', 'merged');

        if ($pin) {
            $add($live()->where('kra_pin', $pin)->pluck('id'), $scores['kra_pin'], 'Same KRA PIN');
        }
        if ($phones->isNotEmpty()) {
            $add($live()->whereIn('phone_norm', $phones)->pluck('id'), $scores['phone'], 'Same phone');
            $add(PartyContact::whereIn('phone_norm', $phones)->whereHas('party', fn ($q) => $q->where('status', '!=', 'merged'))->pluck('party_id'), $scores['phone'], 'Same phone');
        }
        if ($emails->isNotEmpty()) {
            $add($live()->whereIn('email_norm', $emails)->pluck('id'), $scores['email'], 'Same email');
            $add(PartyContact::whereIn('email_norm', $emails)->whereHas('party', fn ($q) => $q->where('status', '!=', 'merged'))->pluck('party_id'), $scores['email'], 'Same email');
        }
        if ($keys->isNotEmpty()) {
            $add($live()->whereIn('name_key', $keys)->pluck('id'), $scores['name'], 'Same name');

            // Fuzzy: compare against parties sharing the first word of the name.
            foreach ($keys as $key) {
                $first = explode(' ', $key)[0];
                if (strlen($first) < 3) {
                    continue;
                }
                $live()->where('name_key', 'like', $first . '%')->whereNotIn('name_key', $keys)->limit(200)->get(['id', 'name_key'])
                    ->each(function ($p) use ($key, $add, $scores, $cfg) {
                        similar_text($key, $p->name_key, $percent);
                        if ($percent >= $cfg['similar_percent']) {
                            $add([$p->id], $scores['similar'], 'Similar name (' . round($percent) . '%)');
                        }
                    });
            }
        }

        $hits = array_filter($hits, fn ($h) => $h['score'] >= $cfg['warn']);
        if (! $hits) {
            return collect();
        }
        $parties = Party::with('suppliers:id,party_id,code,status')->whereKey(array_keys($hits))->get()->keyBy('id');

        return collect($hits)
            ->map(fn ($h, $id) => ['party' => $parties[$id] ?? null, 'score' => min(100, $h['score']), 'reasons' => $h['reasons']])
            ->filter(fn ($h) => $h['party'])
            ->sortByDesc('score')->take($cfg['limit'])->values();
    }

    /** Duplicates strong enough that creating a new party needs confirmation. */
    public function blocking(Collection $candidates): Collection
    {
        return $candidates->filter(fn ($c) => $c['score'] >= config('parties.match.block'));
    }
}
