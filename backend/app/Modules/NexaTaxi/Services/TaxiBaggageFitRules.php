<?php

namespace App\Modules\NexaTaxi\Services;

use App\Models\GeneralSetting;

/**
 * Algemene bagagecombinaties die nog in een normale taxi passen.
 * Geldt voor elke tenant, de website-boeking en de app.
 */
class TaxiBaggageFitRules
{
    public const SETTING_KEY = 'taxi_baggage_fit_blocks';

    /**
     * Soorten die het voertuig niet veranderen, tenzij een blok ze zelf noemt.
     *
     * @var list<string>
     */
    private const OPTIONAL_UNLESS_LISTED = ['hand', 'pets'];

    /**
     * @return list<array{key: string, title: string}>
     */
    public function types(): array
    {
        return [
            ['key' => 'large', 'title' => 'Grote ruimbagage'],
            ['key' => 'small', 'title' => 'Kleine ruimbagage'],
            ['key' => 'hand', 'title' => 'Handbagage'],
            ['key' => 'wheelchair', 'title' => 'Opvouwbare rolstoel'],
            ['key' => 'winter', 'title' => 'Wintersport'],
            ['key' => 'golf', 'title' => 'Golftas'],
            ['key' => 'stroller', 'title' => 'Kinderwagen'],
            ['key' => 'pets', 'title' => 'Huisdieren'],
        ];
    }

    /**
     * Combinaties die nog in een normale taxi passen (kofferbak = 2 grote koffers).
     *
     * @return list<array{id: string, items: list<array{key: string, qty: int}>}>
     */
    public function defaultBlocks(): array
    {
        return $this->normalize([
            ['id' => 'fit-large-2', 'items' => [['key' => 'large', 'qty' => 2]]],
            ['id' => 'fit-small-4', 'items' => [['key' => 'small', 'qty' => 4]]],
            ['id' => 'fit-large-1-small-2', 'items' => [['key' => 'large', 'qty' => 1], ['key' => 'small', 'qty' => 2]]],
            ['id' => 'fit-wheelchair-large', 'items' => [['key' => 'wheelchair', 'qty' => 1], ['key' => 'large', 'qty' => 1]]],
            ['id' => 'fit-wheelchair-2', 'items' => [['key' => 'wheelchair', 'qty' => 2]]],
            ['id' => 'fit-wheelchair-small', 'items' => [['key' => 'wheelchair', 'qty' => 1], ['key' => 'small', 'qty' => 2]]],
            ['id' => 'fit-golf-large', 'items' => [['key' => 'golf', 'qty' => 1], ['key' => 'large', 'qty' => 1]]],
            ['id' => 'fit-golf-2', 'items' => [['key' => 'golf', 'qty' => 2]]],
            ['id' => 'fit-golf-small', 'items' => [['key' => 'golf', 'qty' => 1], ['key' => 'small', 'qty' => 2]]],
            ['id' => 'fit-stroller-large', 'items' => [['key' => 'stroller', 'qty' => 1], ['key' => 'large', 'qty' => 1]]],
            ['id' => 'fit-stroller-2', 'items' => [['key' => 'stroller', 'qty' => 2]]],
            ['id' => 'fit-stroller-small', 'items' => [['key' => 'stroller', 'qty' => 1], ['key' => 'small', 'qty' => 2]]],
            ['id' => 'fit-winter-1', 'items' => [['key' => 'winter', 'qty' => 1]]],
            ['id' => 'fit-wheelchair-golf', 'items' => [['key' => 'wheelchair', 'qty' => 1], ['key' => 'golf', 'qty' => 1]]],
            ['id' => 'fit-wheelchair-stroller', 'items' => [['key' => 'wheelchair', 'qty' => 1], ['key' => 'stroller', 'qty' => 1]]],
            ['id' => 'fit-golf-stroller', 'items' => [['key' => 'golf', 'qty' => 1], ['key' => 'stroller', 'qty' => 1]]],
        ]);
    }

    /**
     * @return list<array{id: string, items: list<array{key: string, qty: int}>}>
     */
    public function blocks(): array
    {
        $raw = GeneralSetting::get(self::SETTING_KEY, null);
        if (! is_string($raw) || trim($raw) === '') {
            return $this->defaultBlocks();
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $this->normalize($decoded) : $this->defaultBlocks();
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    public function save(array $blocks): void
    {
        GeneralSetting::set(
            self::SETTING_KEY,
            json_encode($this->normalize($blocks), JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * @param  array<string, int|float|string>  $quantities
     * @param  list<array{id: string, items: list<array{key: string, qty: int}>}>|null  $blocks
     */
    public function fitsInCar(array $quantities, ?array $blocks = null): bool
    {
        $blocks = $blocks ?? $this->blocks();
        $listed = [];
        foreach ($blocks as $block) {
            foreach ($block['items'] as $item) {
                $listed[$item['key']] = true;
            }
        }

        $active = [];
        foreach ($quantities as $key => $qty) {
            $key = (string) $key;
            $count = (int) $qty;
            if ($key === '' || $count <= 0) {
                continue;
            }
            if (in_array($key, self::OPTIONAL_UNLESS_LISTED, true) && ! isset($listed[$key])) {
                continue;
            }
            $active[$key] = $count;
        }

        if ($active === []) {
            return true;
        }

        foreach ($blocks as $block) {
            $allowed = [];
            foreach ($block['items'] as $item) {
                $allowed[$item['key']] = (int) $item['qty'];
            }
            $fits = true;
            foreach ($active as $key => $count) {
                if ($count > ($allowed[$key] ?? 0)) {
                    $fits = false;
                    break;
                }
            }
            if ($fits) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  mixed  $blocks
     * @return list<array{id: string, items: list<array{key: string, qty: int}>}>
     */
    public function normalize(mixed $blocks): array
    {
        if (! is_array($blocks)) {
            return [];
        }

        $known = [];
        foreach ($this->types() as $type) {
            $known[$type['key']] = true;
        }

        $out = [];
        foreach (array_values($blocks) as $index => $block) {
            if (! is_array($block)) {
                continue;
            }
            $merged = [];
            $items = is_array($block['items'] ?? null) ? $block['items'] : [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $key = trim((string) ($item['key'] ?? ''));
                $qty = (int) ($item['qty'] ?? 0);
                if ($key === '' || ! isset($known[$key]) || $qty <= 0) {
                    continue;
                }
                $merged[$key] = min(20, ($merged[$key] ?? 0) + $qty);
            }
            if ($merged === []) {
                continue;
            }
            $id = trim((string) ($block['id'] ?? ''));
            if ($id === '') {
                $id = 'fit-'.($index + 1);
            }
            $rows = [];
            foreach ($merged as $key => $qty) {
                $rows[] = ['key' => $key, 'qty' => $qty];
            }
            $out[] = ['id' => $id, 'items' => $rows];
        }

        return array_slice($out, 0, 40);
    }
}
