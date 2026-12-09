<?php

namespace App\Services\VoiceCall;

use App\Models\AlertEvent;
use App\Models\Building;
use App\Services\Assistant\AssistantTools;
use Illuminate\Support\Arr;

/**
 * What the AI says first when a call is answered. Written by code from the same records the assistant's
 * get_alert_briefing tool reads, never by the AI, so nothing in the report can be made up: the fire brigade
 * hears where the fire is, who may still be inside and what is in the room before anyone goes in.
 */
class CallScript
{
    public function __construct(private readonly AssistantTools $tools) {}

    /** The report the fire brigade hears when they answer SafeLab's call. */
    public function brigade(AlertEvent $alert): string
    {
        $b = $this->tools->run('get_alert_briefing', ['alert_id' => $alert->id], null);
        $room = $alert->sensorNode?->area;
        $building = $room?->building_id ? Building::query()->find($room->building_id) : null;

        $place = trim(implode(', ', array_filter([$building?->name, $building?->address_or_block])));
        $roomPlace = trim(($b['room'] ?? 'an unnamed room').($room?->floor ? ', '.self::floor($room->floor) : ''));
        $lines = [
            'Hello, this is SafeLab Sentinel, the automatic fire alarm system'.($place !== '' ? " at {$place}" : '').'.',
            ($b['demo'] ?? false) ? 'This is a practice alert for a demonstration, not a real fire.' : null,
            "We are reporting a {$this->kind($b)} in the {$roomPlace}.",
            trim('It started at '.self::clock($b['started'] ?? null).'. '.$this->readings($b)),
            $this->people($b),
            $this->inside($b),
            $b['responding'] ?? [] ? 'Our staff responding: '.self::names($b['responding']).'.' : 'None of our staff has answered the alarm yet.',
            ($b['muster_point'] ?? null) ? "Everyone gathers at {$b['muster_point']}." : null,
            'You can ask me about this fire now, for example how many people are inside, or what chemicals are in the room.',
        ];

        return implode(' ', array_filter($lines));
    }

    /** What a staff member hears first when they call SafeLab AI about an alert, or with no alert. */
    public function staff(?AlertEvent $alert): string
    {
        if (! $alert) {
            return 'SafeLab here. Ask me about alerts, rooms, readings or who is on duty.';
        }
        $b = $this->tools->run('get_alert_briefing', ['alert_id' => $alert->id], null);

        return implode(' ', array_filter([
            "SafeLab here, about alert {$alert->id}: {$this->kind($b)} in the ".($b['room'] ?? 'room').', '.strtolower((string) ($b['status'] ?? '')).'.',
            ($b['demo'] ?? false) ? 'It is a practice alert.' : null,
            $this->people($b),
            'Ask me what to do, who is inside, or whether it is getting worse.',
        ]));
    }

    /** @param array<string, mixed> $b */
    private function kind(array $b): string
    {
        return match ($b['type'] ?? null) {
            'Flame Detected' => 'fire alarm, flame detected,',
            'Smoke Detected' => 'fire alarm, smoke detected,',
            'High Temperature' => 'fire alarm, high temperature,',
            default => 'fire alarm',
        };
    }

    /** @param array<string, mixed> $b */
    private function readings(array $b): string
    {
        $over = collect($b['readings_when_it_started'] ?? [])->where('over_the_level', true)
            ->map(fn (array $r) => $r['reading'] === 'Flame' ? 'flame detected' : strtolower($r['reading']).' '.self::spoken((string) $r['value']))
            ->values()->all();
        $trend = data_get($b, 'trend.direction');

        return ($over ? 'The sensor read '.self::names($over).'.' : '')
            .(in_array($trend, ['rising', 'falling'], true) ? " Readings are {$trend}." : '');
    }

    /** @param array<string, mixed> $b */
    private function people(array $b): ?string
    {
        $inside = Arr::pluck($b['people_signed_in_to_room'] ?? [], 'name');
        $parts = [];
        $parts[] = $inside ? count($inside).' '.self::people_word(count($inside)).' signed in to the room and not signed out: '.self::names($inside).'.' : 'Nobody is signed in to the room, but not everyone signs in.';
        if ($call = $b['roll_call'] ?? null) {
            $missing = [...$call['need_help'], ...$call['on_duty_not_checked_in'], ...$call['signed_in_to_a_lab_not_checked_in']];
            $parts[] = "At the assembly point, {$call['checked_in_safe']} ".self::people_word((int) $call['checked_in_safe']).' checked in safe.';
            foreach ($call['calls_for_help'] ?? [] as $help) {
                // "Siti needs help in Physics Lab, floor 2. She is trapped." Rescuers need the room before anything else.
                $state = array_keys(array_filter(['trapped' => $help['trapped'] ?? null, 'hurt' => $help['injured'] ?? null, 'finding it hard to breathe' => $help['hard_to_breathe'] ?? null]));
                $parts[] = $help['name'].' needs help'.($help['room'] ? ' in '.$help['room'].($help['floor'] ? ', '.self::floor((string) $help['floor']) : '') : '').'.'
                    .($state ? ' They are '.self::names($state).'.' : '');
            }
            if (! isset($call['calls_for_help']) && $call['need_help']) {
                $parts[] = self::names($call['need_help']).(count($call['need_help']) === 1 ? ' needs' : ' need').' help.';
            }
            $unknown = array_values(array_diff($missing, $call['need_help']));
            if ($unknown) {
                $parts[] = 'Not accounted for yet: '.self::names($unknown).'.';
            }
        }

        return implode(' ', $parts);
    }

    /** @param array<string, mixed> $b */
    private function inside(array $b): ?string
    {
        $fire = $b['firefighting'] ?? null;
        if (! $fire) {
            return null;
        }
        $hazards = collect($fire['hazards'])->map(fn (array $h) => strtolower($h['what']).($h['items'] ? ' ('.self::names(array_map(fn (string $item) => trim((string) preg_replace('/\s*\([^)]*\)/', '', $item)), array_slice($h['items'], 0, 3))).')' : ''))->all();

        return ($hazards ? 'Inside the room: '.self::names($hazards).'. ' : '')
            .($fire['water_is_safe'] ? 'Water is safe on this room.' : 'Do not use water.')
            .' '.self::extinguisher((string) preg_replace('/\s*\(ABC\)/', '', (string) $fire['extinguisher_to_use']));
    }

    /** "CO2 or dry powder" reads "Use CO2 or dry powder."; "Dry powder works on most fires" stays a sentence. */
    private static function extinguisher(string $text): string
    {
        return str_contains($text, ' works ') ? ucfirst($text).'.' : "Use {$text}.";
    }

    private static function floor(string $floor): string
    {
        return is_numeric($floor) ? "floor {$floor}" : strtolower($floor).' floor';
    }

    private static function clock(?string $at): string
    {
        return $at ? substr($at, 11, 5) : 'an unknown time';
    }

    /** "60.0 °C" reads as "60 degrees". */
    private static function spoken(string $value): string
    {
        return (string) preg_replace(['/\.0\b/', '/\s*°C/', '/\s*%/'], ['', ' degrees', ' percent'], $value);
    }

    private static function people_word(int $count): string
    {
        return $count === 1 ? 'person' : 'people';
    }

    /** @param list<string> $names */
    private static function names(array $names): string
    {
        $names = array_values(array_filter($names));

        return count($names) <= 1 ? (string) ($names[0] ?? '') : implode(', ', array_slice($names, 0, -1)).' and '.end($names);
    }
}
