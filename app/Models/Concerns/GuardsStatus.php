<?php

namespace App\Models\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * BR14: a record's status can only move along the transitions in config/state_machines.php; every move is audited.
 * Statuses on new records must be a known state.
 */
trait GuardsStatus
{
    public static function bootGuardsStatus(): void
    {
        static::saving(function (self $m) {
            $map = config('state_machines.' . static::class);
            if (! $map || ! $m->isDirty('status')) {
                return;
            }
            $to = (string) $m->getAttribute('status');
            $states = array_keys($map['transitions']);
            if (! in_array($to, $states, true)) {
                throw ValidationException::withMessages(['status' => ($map['label'] ?? class_basename($m)) . ": unknown status \"{$to}\"."]);
            }
            if (! $m->exists) {
                return;
            }
            $from = (string) $m->getRawOriginal('status');
            if ($from === $to || in_array($to, $map['transitions'][$from] ?? [], true)) {
                return;
            }
            throw ValidationException::withMessages(['status' => static::statusText($map, $m, $from)
                . ' cannot move from "' . static::stateLabel($from) . '" to "' . static::stateLabel($to) . '".'
                . (empty($map['transitions'][$from] ?? []) ? ' It is final.' : '')]);
        });

        static::saved(function (self $m) {
            if (! config('state_machines.' . static::class) || ! $m->wasChanged('status') || $m->wasRecentlyCreated) {
                return;
            }
            $from = $m->getRawOriginal('status');   // originals are synced only after the saved event
            audit('state.transition', static::statusText(config('state_machines.' . static::class), $m, (string) $from) . ': '
                . static::stateLabel((string) $from) . ' → ' . static::stateLabel((string) $m->status), $m,
                ['status' => $from], ['status' => $m->status], ['machine' => class_basename($m)]);
        });
    }

    /** States this record may move to next. */
    public function nextStatuses(): array
    {
        return config('state_machines.' . static::class . '.transitions.' . $this->status, []);
    }

    private static function statusText(array $map, $m, string $from): string
    {
        $ref = $m->getAttribute('number') ?? $m->getAttribute('code') ?? $m->getKey();

        return trim(($map['label'] ?? class_basename($m)) . ' ' . $ref);
    }

    private static function stateLabel(string $s): string
    {
        $labels = defined(static::class . '::STATUSES') ? static::STATUSES : [];
        $l = $labels[$s] ?? null;

        return is_array($l) ? (string) ($l[0] ?? $s) : (string) ($l ?? str_replace('_', ' ', $s));
    }
}
