<?php

namespace App\Services;

use App\Models\AssetType;
use App\Models\TelegramBotSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns one spoken or typed sentence about a 3D room ("put a fire extinguisher next to the main door") into a proposal
 * the person confirms: items to add, an item to move, or items to point out. Gemini reads the sentence when it is set up;
 * otherwise built-in word lists in English, Chinese and Malay do. Either way the spot on the floor is worked out here, so
 * items never land in a doorway, on top of each other or outside the room.
 */
final class RoomAssistant
{
    // The 3D room is drawn 10 m across, as in the fire preview.
    private const METRES = 10;

    private const ITEM_GAP = 0.9;

    private const EXIT_CLEAR = 1.2;

    private const WALL_GAP = 0.35;

    private const MAX_COUNT = 5;

    /** Words for each preset shape and the name a new type gets. The longest word found wins, so 垃圾桶 beats 桶. */
    private const ITEM_WORDS = [
        'bin' => ['Waste Bin', '废物桶', ['垃圾桶', '废物桶', 'waste bin', 'trash can', 'rubbish bin', 'tong sampah', 'bin']],
        'fume_hood' => ['Fume Hood', '通风橱', ['通风橱', '通风柜', '抽风柜', 'fume hood', 'kebuk wasap']],
        'extinguisher' => ['Fire Extinguisher', '灭火器', ['灭火器', 'fire extinguisher', 'extinguisher', 'alat pemadam api', 'pemadam api']],
        'cylinder' => ['Gas Cylinder', '气瓶', ['气瓶', '钢瓶', '煤气罐', 'gas cylinder', 'cylinder', 'silinder gas', 'silinder', 'tong gas']],
        'rack' => ['Server Rack', '服务器机柜', ['服务器', '机柜', '机架', 'server rack', 'server', 'rak pelayan']],
        'cabinet' => ['Storage Cabinet', '储物柜', ['储物柜', '柜子', '柜', 'cabinet', 'cupboard', 'locker', 'almari', 'kabinet']],
        'bench' => ['Lab Bench', '实验台', ['实验台', '工作台', '桌子', '桌', 'lab bench', 'bench', 'table', 'desk', 'meja']],
        'drum' => ['Chemical Drum', '化学桶', ['化学桶', '化学品', '试剂', '桶', 'chemical drum', 'chemical', 'drum', 'barrel', 'bahan kimia', 'tong kimia']],
        'box' => ['Box', '箱子', ['箱子', '箱', '盒子', 'box', 'kotak']],
    ];

    private const ACTION_WORDS = [
        'find' => ['在哪', '哪里', '哪儿', '在什么地方', '找一下', '找', 'where', 'find', 'locate', 'show me', 'di mana', 'cari'],
        'move' => ['搬', '移', '挪', 'move', 'shift', 'relocate', 'pindahkan', 'pindah', 'alihkan', 'alih'],
        'add' => ['加', '添', '放', '摆', '装', '新增', 'add', 'put', 'place', 'install', 'tambah', 'letak', 'pasang', 'taruh'],
    ];

    /** Places in the room people point to. Directions follow the plan view: left is the left of the screen, top is the back. */
    private const ANCHOR_WORDS = [
        'emergency_exit' => ['紧急出口', '安全出口', '出口', 'emergency exit', 'fire exit', 'exit', 'pintu kecemasan', 'keluar'],
        'door' => ['主门', '大门', '门口', '门', 'main door', 'doorway', 'door', 'entrance', 'pintu utama', 'pintu'],
        'sensor' => ['传感器', '感应器', '探测器', 'sensor', 'detector', 'pengesan'],
        'middle' => ['正中间', '中间', '中央', 'middle', 'centre', 'center', 'tengah'],
        'corner:tl' => ['左上角', '左上', 'top left', 'back left', 'kiri atas'],
        'corner:tr' => ['右上角', '右上', 'top right', 'back right', 'kanan atas'],
        'corner:bl' => ['左下角', '左下', 'bottom left', 'front left', 'kiri bawah'],
        'corner:br' => ['右下角', '右下', 'bottom right', 'front right', 'kanan bawah'],
        'corner' => ['角落', '墙角', 'corner', 'sudut', 'penjuru'],
        'wall:l' => ['左边', '左墙', '左侧', 'left', 'kiri'],
        'wall:r' => ['右边', '右墙', '右侧', 'right', 'kanan'],
        'wall:t' => ['后面', '后墙', '上面', 'back wall', 'back', 'top', 'belakang'],
        'wall:b' => ['前面', '前墙', '下面', 'front wall', 'front', 'bottom', 'depan'],
        'wall' => ['靠墙', '墙边', '墙', 'wall', 'dinding'],
    ];

    private const PLACE_NAMES = [
        'middle' => ['in the middle of the room', '房间中间'],
        'corner:tl' => ['in the back left corner', '左上角'],
        'corner:tr' => ['in the back right corner', '右上角'],
        'corner:bl' => ['in the front left corner', '左下角'],
        'corner:br' => ['in the front right corner', '右下角'],
        'wall:l' => ['by the left wall', '左边墙边'],
        'wall:r' => ['by the right wall', '右边墙边'],
        'wall:t' => ['by the back wall', '后墙边'],
        'wall:b' => ['by the front wall', '前墙边'],
    ];

    private const NUMBERS = ['一' => 1, '两' => 2, '二' => 2, '三' => 3, '四' => 4, '五' => 5, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5];

    public function __construct(private readonly AssetAppearanceService $appearances) {}

    /**
     * @param  array<string, mixed>  $scene  the RoomThreeDSceneService payload (positions are 0..1 across the room)
     * @param  Collection<int, AssetType>  $types  active asset types
     * @return array<string, mixed>
     */
    public function interpret(string $text, array $scene, Collection $types, bool $canChange = true): array
    {
        $text = trim($text);
        $zh = (bool) preg_match('/\p{Han}/u', $text);
        $say = fn (string $english, string $chinese): string => $zh ? $chinese : $english;
        if ($text === '') {
            return $this->help($say);
        }
        $intent = $this->readWithGemini($text, $scene, $types) ?? $this->readWithWords($text, $scene, $types);
        $intent['zh'] = $zh;
        if ($intent['action'] !== 'find' && ! $canChange) {
            return ['kind' => 'message', 'tone' => 'warning', 'text' => $text, 'summary' => $say('You can look around this room, but adding or moving items needs the asset manager role.', '你可以查看这个房间，但加东西或搬东西需要资产管理权限。')];
        }

        return match ($intent['action']) {
            'find' => $this->find($intent, $scene, $text, $say),
            'move' => $this->move($intent, $scene, $text, $say),
            'add' => $this->add($intent, $scene, $types, $text, $say),
            default => $this->help($say, $text),
        };
    }

    /** @return array<string, mixed> */
    private function help(\Closure $say, string $text = ''): array
    {
        return ['kind' => 'message', 'tone' => 'muted', 'text' => $text, 'summary' => $say(
            'Try "add a fire extinguisher next to the main door", "move the chemical drum to the back left corner" or "where are the exits?".',
            '可以这样说：「在主门旁边加一个灭火器」「把化学桶搬到左上角」「出口在哪里」。',
        )];
    }

    /**
     * Built-in reading of the sentence.
     *
     * @return array<string, mixed>
     */
    private function readWithWords(string $text, array $scene, Collection $types): array
    {
        $lower = Str::lower($text);
        $action = $this->longestMatch($lower, self::ACTION_WORDS);
        $item = $this->longestMatch($lower, array_map(fn (array $entry): array => $entry[2], self::ITEM_WORDS));
        $type = $types->filter(fn (AssetType $type): bool => $type->name !== '' && str_contains($lower, Str::lower($type->name)))
            ->sortByDesc(fn (AssetType $type): int => mb_strlen($type->name))->first();
        $target = $this->namedAsset($lower, $scene);

        return [
            'action' => $action ?? ($item || $type ? 'add' : null),
            'shape' => $item,
            'typeId' => $type?->id,
            'target' => $target,
            'anchor' => $this->anchorIn($lower, $scene, $target ? [$target['id']] : []),
            'count' => $this->countIn($lower),
            'value' => $this->valueIn($text),
            'name' => $this->nameIn($text),
        ];
    }

    /**
     * Gemini reads the sentence when it is set up, and hands back the same plain fields the word lists produce.
     *
     * @return array<string, mixed>|null
     */
    private function readWithGemini(string $text, array $scene, Collection $types): ?array
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting?->gemini_api_key) {
            return null;
        }
        $shapes = implode(', ', array_keys(AssetAppearanceService::SHAPES));
        $instruction = implode(' ', [
            'You read one instruction about a laboratory room shown in 3D. The person may write English, Chinese or Malay.',
            'Return JSON only with: action (add, move or find), item (the thing to add, move or find, in English),',
            "shape (one of: {$shapes}, or null), type (the exact name from the types list that fits, or null),",
            'target (the exact name of an existing item to move or find, or null),',
            'anchor (the exact label of a door, exit, item or sensor it should go near, or one of: middle, corner, corner:tl, corner:tr, corner:bl, corner:br, wall, wall:l, wall:r, wall:t, wall:b; or null),',
            'count (1 to 5), value (a number in RM or null) and name (a name the person gave or null).',
            'Left, right, top (back) and bottom (front) follow the top view of the room.',
        ]);
        $context = [
            'instruction' => $text,
            'types' => $types->pluck('name')->values(),
            'items' => collect($scene['assets'] ?? [])->pluck('name')->values(),
            'doors_and_exits' => collect($scene['features'] ?? [])->map(fn (array $feature): string => "{$feature['label']} ({$feature['type']})")->values(),
            'sensors' => collect($scene['sensors'] ?? [])->pluck('code')->values(),
        ];
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ];
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$setting->gemini_model}:generateContent?key={$setting->gemini_api_key}";
        try {
            $answer = json_decode((string) data_get(Http::timeout(12)->post($url, $payload)->throw()->json(), 'candidates.0.content.parts.0.text', ''), true);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($answer) || ! in_array($answer['action'] ?? null, ['add', 'move', 'find'], true)) {
            return null;
        }
        $words = $this->readWithWords($text, $scene, $types);
        $type = $types->first(fn (AssetType $type): bool => Str::lower($type->name) === Str::lower((string) ($answer['type'] ?? '')));
        $target = $this->namedAsset(Str::lower((string) ($answer['target'] ?? '')), $scene) ?? $words['target'];
        $anchorText = Str::lower((string) ($answer['anchor'] ?? ''));
        $anchor = isset(self::PLACE_NAMES[$anchorText]) || in_array($anchorText, ['corner', 'wall'], true)
            ? ['kind' => $anchorText]
            : ($anchorText !== '' ? $this->anchorIn($anchorText, $scene, $target ? [$target['id']] : []) : null);

        return [
            'action' => $answer['action'],
            'shape' => isset(AssetAppearanceService::SHAPES[$answer['shape'] ?? '']) ? $answer['shape'] : $words['shape'],
            'typeId' => $type?->id ?? $words['typeId'],
            'target' => $target,
            'anchor' => $anchor ?? $words['anchor'],
            'count' => max(1, min(self::MAX_COUNT, (int) ($answer['count'] ?? $words['count']))),
            'value' => is_numeric($answer['value'] ?? null) ? (float) $answer['value'] : $words['value'],
            'name' => filled($answer['name'] ?? null) ? Str::limit(trim((string) $answer['name']), 60, '') : $words['name'],
        ];
    }

    /** @return array<string, mixed> */
    private function add(array $intent, array $scene, Collection $types, string $text, \Closure $say): array
    {
        if (empty($scene['sensors'])) {
            return ['kind' => 'message', 'tone' => 'warning', 'text' => $text, 'summary' => $say('Add a sensor to this room first, so new items have a sensor watching them.', '这个房间还没有传感器，先加一个传感器，新东西才有人看着。')];
        }
        $type = $intent['typeId'] ? $types->firstWhere('id', $intent['typeId']) : null;
        $shape = $intent['shape'];
        if (! $type && $shape) {
            $words = array_map('mb_strtolower', [self::ITEM_WORDS[$shape][0], ...self::ITEM_WORDS[$shape][2]]);
            $type = $types->first(fn (AssetType $type): bool => in_array(Str::lower($type->name), $words, true))
                ?? $types->first(fn (AssetType $type): bool => $this->appearances->forType($type)['shape'] === $shape);
        }
        if (! $type && ! $shape) {
            return $this->help($say, $text);
        }
        $appearance = $type ? $this->appearances->forType($type) : ['shape' => $shape, 'color' => AssetAppearanceService::SHAPE_COLORS[$shape]];
        $typeName = $type?->name ?? self::ITEM_WORDS[$shape][0];
        // A type picked only by its shape can have a broad name ("Fire Safety Equipment"), so the item is named after what was said.
        $itemName = $intent['name'] ?: ($shape && $type?->id !== $intent['typeId'] ? self::ITEM_WORDS[$shape][0] : $typeName);
        $anchor = $intent['anchor'] ?? ($appearance['shape'] === 'extinguisher' ? $this->wayOutAnchor($scene) : null) ?? ['kind' => 'wall'];
        $place = $this->resolveAnchor($anchor, $scene);
        $taken = $this->assetPoints($scene);
        $spots = [];
        for ($index = 0; $index < $intent['count']; $index++) {
            $spot = $this->freeSpot($place, $scene, $taken);
            if (! $spot) {
                break;
            }
            $spots[] = $spot;
            $taken[] = $spot;
        }
        if (! $spots) {
            return ['kind' => 'message', 'tone' => 'warning', 'text' => $text, 'summary' => $say('There is no free floor near there. Try another spot, or click the floor yourself with Add item.', '那附近没有空位了，换个位置说说看，或者用 Add item 自己点地板放。')];
        }
        $names = $this->numberedNames($itemName, count($spots), $scene);
        $where = $this->placeName($place, $intent['zh']);
        $first = $names[0].(count($names) > 1 ? ($intent['zh'] ? ' 等 '.count($names).' 个' : ' and '.(count($names) - 1).' more') : '');

        return [
            'kind' => 'add',
            'text' => $text,
            'summary' => $say("Add {$first} {$where}?", "把 {$first} 放在{$where}？"),
            'reason' => $intent['anchor'] === null && $appearance['shape'] === 'extinguisher'
                ? $say('Extinguishers go beside a way out, so people can grab one on the way.', '灭火器放在出口旁边，大家往外走时顺手就能拿到。')
                : null,
            'typeId' => $type?->id,
            'newType' => $type ? null : ['name' => $typeName, 'shape' => $shape, 'color' => $appearance['color']],
            'shape' => $appearance['shape'],
            'color' => $appearance['color'],
            'value' => $intent['value'],
            'items' => array_map(fn (string $name, array $spot): array => ['name' => $name, 'position' => $this->toRoom($spot)], $names, $spots),
        ];
    }

    /** @return array<string, mixed> */
    private function move(array $intent, array $scene, string $text, \Closure $say): array
    {
        $asset = $intent['target'] ?? $this->assetOfShape($intent['shape'], $scene);
        if (! $asset) {
            return ['kind' => 'message', 'tone' => 'warning', 'text' => $text, 'summary' => $say('Which item? Say its name as it shows in the room, for example "move Acetone Stock to the left wall".', '要搬哪一个？请说出房间里显示的名字，例如「把 Acetone Stock 搬到左边墙」。')];
        }
        if (! $intent['anchor']) {
            return ['kind' => 'message', 'tone' => 'warning', 'text' => $text, 'summary' => $say("Where should {$asset['name']} go? For example \"next to the emergency exit\".", "{$asset['name']} 要搬到哪里？例如「紧急出口旁边」。")];
        }
        $place = $this->resolveAnchor($intent['anchor'], $scene);
        $taken = $this->assetPoints($scene, [$asset['id']]);
        $spot = $this->freeSpot($place, $scene, $taken);
        if (! $spot) {
            return ['kind' => 'message', 'tone' => 'warning', 'text' => $text, 'summary' => $say('There is no free floor near there. Try another spot.', '那附近没有空位了，换个位置说说看。')];
        }
        $appearance = $asset['appearance'] ?? ['shape' => 'box', 'color' => AssetAppearanceService::SHAPE_COLORS['box']];

        return [
            'kind' => 'move',
            'text' => $text,
            'summary' => $say('Move '.$asset['name'].' '.preg_replace('/^in the /', 'to the ', $this->placeName($place, false)).'?', "把 {$asset['name']} 搬到{$this->placeName($place, true)}？"),
            'assetId' => $asset['id'],
            'shape' => $appearance['shape'],
            'color' => $appearance['color'],
            'from' => $asset['position'],
            'items' => [['name' => $asset['name'], 'position' => $this->toRoom($spot)]],
        ];
    }

    /** @return array<string, mixed> */
    private function find(array $intent, array $scene, string $text, \Closure $say): array
    {
        $anchorKind = $intent['anchor']['asked'] ?? $intent['anchor']['kind'] ?? null;
        $assets = collect($scene['assets'] ?? []);
        $found = match (true) {
            (bool) $intent['target'] => collect([$intent['target']]),
            (bool) $intent['shape'] => $assets->filter(fn (array $asset): bool => ($asset['appearance']['shape'] ?? null) === $intent['shape']),
            // People leave by doors too, so asking for exits shows doors when no emergency exit is marked.
            in_array($anchorKind, ['emergency_exit', 'door'], true) => $this->waysOut($scene, $anchorKind),
            $anchorKind === 'feature' => collect([['name' => $intent['anchor']['label'], 'position' => $intent['anchor']['position']]]),
            $anchorKind === 'sensor' => collect($scene['sensors'] ?? [])->map(fn (array $sensor): array => ['name' => $sensor['code'], 'position' => $sensor['position']]),
            default => collect(),
        };
        $found = $found->map(fn (array $item): array => ['name' => $item['name'] ?? $item['code'] ?? '', 'position' => $item['position']])->values();
        if ($found->isEmpty()) {
            return ['kind' => 'message', 'tone' => 'muted', 'text' => $text, 'summary' => $say('I could not find that in this room.', '这个房间里没有找到。')];
        }
        $names = $found->pluck('name')->implode($intent['zh'] ? '、' : ', ');

        return [
            'kind' => 'find',
            'text' => $text,
            'summary' => $say("Found {$found->count()}: {$names}. They are marked in the room.", "找到 {$found->count()} 个：{$names}，已经在房间里标出来了。"),
            'items' => $found->all(),
        ];
    }

    /**
     * The first free spot around a place: rings further and further out, keeping doorways, walls and other items clear.
     * Along a wall the spot hugging the wall wins, so new items line the walls like real furniture.
     *
     * @param  array{point: array{0: float, 1: float}, start: float, hug: bool}  $place  metres
     * @param  list<array{0: float, 1: float}>  $taken  metres
     * @return array{0: float, 1: float}|null
     */
    private function freeSpot(array $place, array $scene, array $taken): ?array
    {
        $polygon = $this->polygon($scene);
        $exits = collect($scene['features'] ?? [])->filter(fn (array $feature): bool => in_array($feature['type'], ['emergency_exit', 'door'], true))
            ->map(fn (array $feature): array => $this->toMetres($feature['position']))->values()->all();
        for ($radius = $place['start']; $radius <= 9; $radius += 0.4) {
            $best = null;
            $steps = $radius < 0.01 ? 1 : 32;
            for ($step = 0; $step < $steps; $step++) {
                $angle = $step / $steps * M_PI * 2;
                $point = [$place['point'][0] + cos($angle) * $radius, $place['point'][1] + sin($angle) * $radius];
                $wall = $this->wallDistance($point, $polygon);
                if (! $this->inside($point, $polygon) || $wall < self::WALL_GAP
                    || collect($taken)->contains(fn (array $other): bool => $this->distance($point, $other) < self::ITEM_GAP)
                    || collect($exits)->contains(fn (array $exit): bool => $this->distance($point, $exit) < self::EXIT_CLEAR)) {
                    continue;
                }
                $score = $place['hug'] ? $wall : 0;
                if (! $best || $score < $best[1]) {
                    $best = [$point, $score];
                }
            }
            if ($best) {
                return $best[0];
            }
        }

        return null;
    }

    /** @return array{point: array{0: float, 1: float}, start: float, hug: bool, label: string|null, kind: string} */
    private function resolveAnchor(array $anchor, array $scene): array
    {
        $polygon = $this->polygon($scene);
        $xs = array_column($polygon, 0);
        $ys = array_column($polygon, 1);
        [$minX, $maxX, $minY, $maxY] = [min($xs), max($xs), min($ys), max($ys)];
        $kind = $anchor['kind'];
        if (in_array($kind, ['corner', 'wall'], true)) {
            $options = $kind === 'corner' ? ['corner:tl', 'corner:tr', 'corner:bl', 'corner:br'] : ['wall:l', 'wall:r', 'wall:t', 'wall:b'];
            $taken = $this->assetPoints($scene);
            // The emptiest corner or wall.
            $kind = collect($options)->sortByDesc(function (string $option) use ($scene, $taken): float {
                $point = $this->resolveAnchor(['kind' => $option], $scene)['point'];

                return collect($taken)->map(fn (array $other): float => $this->distance($point, $other))->min() ?? 99;
            })->first();
        }

        return match (true) {
            in_array($kind, ['feature', 'asset', 'sensor'], true) => [
                'point' => $this->toMetres($anchor['position']),
                'start' => $kind === 'feature' ? self::EXIT_CLEAR + 0.1 : ($kind === 'asset' ? self::ITEM_GAP + 0.1 : 0.6),
                'hug' => $kind !== 'sensor',
                'label' => $anchor['label'],
                'kind' => $kind,
            ],
            $kind === 'middle' => ['point' => [array_sum($xs) / count($xs), array_sum($ys) / count($ys)], 'start' => 0, 'hug' => false, 'label' => null, 'kind' => $kind],
            str_starts_with($kind, 'corner:') => [
                'point' => [str_ends_with($kind, 'l') ? $minX : $maxX, str_contains($kind, ':t') ? $minY : $maxY],
                'start' => 0.5, 'hug' => true, 'label' => null, 'kind' => $kind,
            ],
            default => [
                'point' => match ($kind) {
                    'wall:l' => [$minX, ($minY + $maxY) / 2],
                    'wall:r' => [$maxX, ($minY + $maxY) / 2],
                    'wall:t' => [($minX + $maxX) / 2, $minY],
                    default => [($minX + $maxX) / 2, $maxY],
                },
                'start' => 0.4, 'hug' => true, 'label' => null, 'kind' => in_array($kind, ['wall:l', 'wall:r', 'wall:t'], true) ? $kind : 'wall:b',
            ],
        };
    }

    /**
     * A door, exit, item or sensor named in the sentence (by its label), or a kind of place (door, middle, left wall...).
     *
     * @param  list<int>  $skipAssets
     * @return array<string, mixed>|null
     */
    private function anchorIn(string $lower, array $scene, array $skipAssets = []): ?array
    {
        $named = collect([
            ...collect($scene['features'] ?? [])->map(fn (array $feature): array => ['kind' => 'feature', 'label' => (string) $feature['label'], 'position' => $feature['position'], 'type' => $feature['type']]),
            ...collect($scene['assets'] ?? [])->reject(fn (array $asset): bool => in_array($asset['id'], $skipAssets, true))->map(fn (array $asset): array => ['kind' => 'asset', 'label' => (string) $asset['name'], 'position' => $asset['position']]),
            ...collect($scene['sensors'] ?? [])->map(fn (array $sensor): array => ['kind' => 'sensor', 'label' => (string) $sensor['code'], 'position' => $sensor['position']]),
        ])->filter(fn (array $place): bool => mb_strlen($place['label']) >= 2 && str_contains($lower, Str::lower($place['label'])))
            ->sortByDesc(fn (array $place): int => mb_strlen($place['label']))->first();
        if ($named) {
            return $named;
        }
        $kind = $this->longestMatch($lower, self::ANCHOR_WORDS);
        if (in_array($kind, ['emergency_exit', 'door'], true)) {
            $features = collect($scene['features'] ?? [])->filter(fn (array $feature): bool => in_array($feature['type'], ['emergency_exit', 'door'], true));
            $feature = $features->firstWhere('type', $kind) ?? $features->first();

            return $feature ? ['kind' => 'feature', 'label' => (string) $feature['label'], 'position' => $feature['position'], 'type' => $feature['type'], 'asked' => $kind] : ['kind' => 'wall', 'asked' => $kind];
        }
        if ($kind === 'sensor') {
            $sensor = $scene['sensors'][0] ?? null;

            return $sensor ? ['kind' => 'sensor', 'label' => (string) $sensor['code'], 'position' => $sensor['position'], 'asked' => 'sensor'] : null;
        }

        return $kind ? ['kind' => $kind] : null;
    }

    private function waysOut(array $scene, string $asked): Collection
    {
        $features = collect($scene['features'] ?? [])->filter(fn (array $feature): bool => in_array($feature['type'], ['emergency_exit', 'door'], true));
        $exits = $features->where('type', 'emergency_exit');
        $chosen = $asked === 'emergency_exit' && $exits->isNotEmpty() ? $exits : ($asked === 'door' ? $features->where('type', 'door') : $features);

        return $chosen->map(fn (array $feature): array => ['name' => $feature['label'] ?: 'Exit', 'position' => $feature['position']]);
    }

    /** An emergency exit, else a door: where an extinguisher goes when no place is named. */
    private function wayOutAnchor(array $scene): ?array
    {
        $features = collect($scene['features'] ?? []);
        $feature = $features->firstWhere('type', 'emergency_exit') ?? $features->firstWhere('type', 'door');

        return $feature ? ['kind' => 'feature', 'label' => (string) $feature['label'], 'position' => $feature['position']] : null;
    }

    /** @return array<string, mixed>|null the longest existing item name in the sentence */
    private function namedAsset(string $lower, array $scene): ?array
    {
        if ($lower === '') {
            return null;
        }

        return collect($scene['assets'] ?? [])
            ->filter(fn (array $asset): bool => mb_strlen((string) $asset['name']) >= 2 && str_contains($lower, Str::lower((string) $asset['name'])))
            ->sortByDesc(fn (array $asset): int => mb_strlen((string) $asset['name']))->first();
    }

    private function assetOfShape(?string $shape, array $scene): ?array
    {
        return $shape ? collect($scene['assets'] ?? [])->first(fn (array $asset): bool => ($asset['appearance']['shape'] ?? null) === $shape) : null;
    }

    /** @param array<string, list<string>> $groups */
    private function longestMatch(string $lower, array $groups): ?string
    {
        $best = null;
        foreach ($groups as $key => $words) {
            foreach ($words as $word) {
                $hit = preg_match('/\p{Han}/u', $word) ? str_contains($lower, $word) : (bool) preg_match('/(?<![a-z])'.preg_quote($word, '/').'(?:s|es)?(?![a-z])/u', $lower);
                if ($hit && (! $best || mb_strlen($word) > mb_strlen($best[1]))) {
                    $best = [$key, $word];
                }
            }
        }

        return $best ? (string) $best[0] : null;
    }

    private function countIn(string $lower): int
    {
        if (preg_match('/(\d+)\s*(个|台|只|张|件|把|buah|unit|units|x)/u', $lower, $match)) {
            return max(1, min(self::MAX_COUNT, (int) $match[1]));
        }
        foreach (self::NUMBERS as $word => $number) {
            $pattern = preg_match('/\p{Han}/u', $word) ? '/'.$word.'(个|台|只|张|件|把)/u' : '/(?<![a-z])'.$word.'(?![a-z])/u';
            if ($number > 1 && preg_match($pattern, $lower)) {
                return $number;
            }
        }

        return 1;
    }

    private function valueIn(string $text): ?float
    {
        foreach (['/RM\s*(?<n>[\d,]+(?:\.\d+)?)/iu', '/(?<n>[\d,]+(?:\.\d+)?)\s*(?:块|令吉|马币|ringgit)/iu', '/(?:价值|worth|bernilai|harga)\s*(?<n>[\d,]+(?:\.\d+)?)/iu'] as $pattern) {
            if (preg_match($pattern, $text, $match)) {
                return (float) str_replace(',', '', $match['n']);
            }
        }

        return null;
    }

    private function nameIn(string $text): ?string
    {
        if (preg_match('/(?:叫做|叫|名字是|名为|called|named|bernama)\s*[「"“\']?([^「」"”\',，。.]+)/iu', $text, $match)) {
            return Str::limit(trim($match[1]), 60, '') ?: null;
        }

        return null;
    }

    /** @return list<string> */
    private function numberedNames(string $base, int $count, array $scene): array
    {
        $used = collect($scene['assets'] ?? [])->map(fn (array $asset): string => Str::lower((string) $asset['name']))->all();
        $names = [];
        for ($number = 1; count($names) < $count; $number++) {
            $name = $number === 1 ? $base : "{$base} {$number}";
            if (! in_array(Str::lower($name), $used, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    private function placeName(array $place, bool $zh): string
    {
        if ($place['label']) {
            return $zh ? " {$place['label']} 旁边" : "next to {$place['label']}";
        }

        return self::PLACE_NAMES[$place['kind']][$zh ? 1 : 0] ?? ($zh ? '墙边' : 'by a wall');
    }

    /** @return list<array{0: float, 1: float}> */
    private function assetPoints(array $scene, array $skip = []): array
    {
        return collect($scene['assets'] ?? [])->reject(fn (array $asset): bool => in_array($asset['id'], $skip, true))
            ->map(fn (array $asset): array => $this->toMetres($asset['position']))->values()->all();
    }

    /** @return list<array{0: float, 1: float}> */
    private function polygon(array $scene): array
    {
        return array_map(fn (array $point): array => $this->toMetres($point), $scene['boundary']['polygon'] ?? []);
    }

    private function toMetres(array $point): array
    {
        return [(float) $point[0] * self::METRES, (float) $point[1] * self::METRES];
    }

    private function toRoom(array $point): array
    {
        return [round($point[0] / self::METRES, 4), round($point[1] / self::METRES, 4)];
    }

    private function distance(array $a, array $b): float
    {
        return hypot($a[0] - $b[0], $a[1] - $b[1]);
    }

    private function inside(array $point, array $polygon): bool
    {
        $inside = false;
        for ($i = 0, $j = count($polygon) - 1; $i < count($polygon); $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];
            if (($yi > $point[1]) !== ($yj > $point[1]) && $point[0] < ($xj - $xi) * ($point[1] - $yi) / (($yj - $yi) ?: 0.000001) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function wallDistance(array $point, array $polygon): float
    {
        $nearest = INF;
        foreach ($polygon as $index => $start) {
            $end = $polygon[($index + 1) % count($polygon)];
            $dx = $end[0] - $start[0];
            $dy = $end[1] - $start[1];
            $t = max(0, min(1, (($point[0] - $start[0]) * $dx + ($point[1] - $start[1]) * $dy) / max($dx * $dx + $dy * $dy, 0.000001)));
            $nearest = min($nearest, hypot($start[0] + $dx * $t - $point[0], $start[1] + $dy * $t - $point[1]));
        }

        return $nearest;
    }
}
