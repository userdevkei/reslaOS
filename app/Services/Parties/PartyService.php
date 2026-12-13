<?php

namespace App\Services\Parties;

use App\Models\Party;
use App\Models\PartyContact;
use App\Models\User;
use App\Services\Workflow\Flow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** FND-02: create/update parties with matching keys, contacts, role tags and merge of duplicates. */
class PartyService
{
    public function __construct(private PartyMatcher $matcher) {}

    /** Columns a party form may set. */
    public const FIELDS = ['kind', 'display_name', 'legal_name', 'first_name', 'last_name', 'kra_pin', 'registration_no', 'phone', 'phone_alt',
                           'email', 'website', 'address', 'city', 'country', 'notes'];

    /**
     * @param bool $confirmed the user ticked "this is a different organisation" after seeing strong duplicates
     */
    public function create(array $data, ?User $by, array $roles = [], bool $confirmed = false): Party
    {
        $data = $this->clean($data);
        if (! $confirmed && ($dupes = $this->matcher->blocking($this->matcher->candidates($data)))->isNotEmpty()) {
            throw ValidationException::withMessages(['duplicates' => 'Possible duplicate of ' . $dupes->map(fn ($d) => $d['party']->display_name . ' (' . implode(', ', $d['reasons']) . ')')->implode('; ')
                . '. Use the existing record, or tick "This is a different organisation" to create it anyway.']);
        }

        return Party::create($data + ['roles' => array_values(array_unique($roles)), 'status' => 'active', 'created_by' => $by?->id]);
    }

    public function update(Party $party, array $data): Party
    {
        $this->assertLive($party);
        $party->fill($this->clean($data))->save();

        return $party;
    }

    public function addRole(Party $party, string $role): void
    {
        if (! $party->hasRole($role)) {
            $party->forceFill(['roles' => array_values(array_unique([...($party->roles ?? []), $role]))])->save();
        }
    }

    public function saveContact(Party $party, array $data, ?PartyContact $contact = null): PartyContact
    {
        $this->assertLive($party);

        return DB::transaction(function () use ($party, $data, $contact) {
            $data['phone_norm'] = PartyMatcher::phone($data['phone'] ?? null);
            $data['email_norm'] = PartyMatcher::email($data['email'] ?? null);
            $data['is_primary'] = ! empty($data['is_primary']) || ! $party->contacts()->exists();
            if ($data['is_primary']) {
                $party->contacts()->when($contact, fn ($q) => $q->whereKeyNot($contact->id))->where('is_primary', true)->get()
                    ->each(fn ($c) => $c->forceFill(['is_primary' => false])->save());
            }
            $contact ??= new PartyContact(['party_id' => $party->id]);
            $contact->fill($data)->save();

            return $contact;
        });
    }

    public function deleteContact(PartyContact $contact): void
    {
        $contact->delete();
    }

    /**
     * Merge $duplicate into $survivor: every reference (config parties.references) moves across, empty fields on the
     * survivor are filled from the duplicate, roles are combined and the duplicate is kept as "merged" with a pointer.
     */
    public function merge(Party $survivor, Party $duplicate, User $by, ?string $note = null): Party
    {
        if ($survivor->is($duplicate)) {
            throw ValidationException::withMessages(['merge' => 'Choose two different parties.']);
        }
        $this->assertLive($survivor);
        $this->assertLive($duplicate);

        return DB::transaction(function () use ($survivor, $duplicate, $by, $note) {
            $survivor = Party::lockForUpdate()->findOrFail($survivor->id);
            $duplicate = Party::lockForUpdate()->findOrFail($duplicate->id);

            $moved = [];
            foreach (config('parties.references', []) as $table => $column) {
                $moved[$table] = DB::table($table)->where($column, $duplicate->id)->update([$column => $survivor->id, 'updated_at' => now()]);
            }

            $fill = [];
            foreach (self::FIELDS as $f) {
                if (blank($survivor->{$f}) && filled($duplicate->{$f})) {
                    $fill[$f] = $duplicate->{$f};
                }
            }
            $fill['roles'] = array_values(array_unique([...($survivor->roles ?? []), ...($duplicate->roles ?? [])]));
            if (filled($duplicate->notes)) {
                $fill['notes'] = trim(($survivor->notes ? $survivor->notes . "\n" : '') . "[Merged from {$duplicate->display_name}] {$duplicate->notes}");
            }
            $survivor->fill($this->clean(array_merge($survivor->only(self::FIELDS), $fill)) + ['roles' => $fill['roles']])->save();

            // Only one primary contact after the move.
            $primaries = $survivor->contacts()->where('is_primary', true)->get();
            $primaries->skip(1)->each(fn ($c) => $c->forceFill(['is_primary' => false])->save());

            $duplicate->forceFill(['status' => 'merged', 'merged_into_id' => $survivor->id])->save();

            audit('party.merged', "Merged party {$duplicate->display_name} into {$survivor->display_name}" . ($note ? ": {$note}" : ''), $survivor, [], [],
                ['duplicate_id' => $duplicate->id, 'moved' => $moved]);
            Flow::event('party.merged', $survivor, ['duplicate_id' => $duplicate->id, 'moved' => $moved, 'by' => $by->id]);

            return $survivor;
        });
    }

    /* ------------------------------------------------------------------ */

    private function clean(array $data): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        foreach ($data as $k => $v) {
            $data[$k] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        }
        if (($data['kind'] ?? null) === 'person' && blank($data['display_name'] ?? null)) {
            $data['display_name'] = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        }
        if (array_key_exists('kra_pin', $data)) {
            $data['kra_pin'] = PartyMatcher::pin($data['kra_pin']);
        }
        if (array_key_exists('phone', $data)) {
            $data['phone_norm'] = PartyMatcher::phone($data['phone']);
        }
        if (array_key_exists('email', $data)) {
            $data['email_norm'] = PartyMatcher::email($data['email']);
        }
        if (array_key_exists('display_name', $data)) {
            $data['name_key'] = PartyMatcher::nameKey($data['legal_name'] ?? null ?: $data['display_name']);
        }

        return $data;
    }

    private function assertLive(Party $party): void
    {
        if ($party->status === 'merged') {
            throw ValidationException::withMessages(['party' => "{$party->display_name} was merged into another record — edit that one."]);
        }
    }
}
