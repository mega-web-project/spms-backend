<?php

namespace App\Support;

/**
 * Goods and way bill lines as they arrive in a request.
 *
 * "items" is the older shape (description, unit, reference_doc). "waybill_entries" is
 * what the way bill form sends. Every line must be complete: an incomplete one is
 * rejected with a message, never dropped.
 */
class GoodsLines
{
    public static function rules(): array
    {
        $quantity = 'required|numeric|gt:0|max:99999999';

        return [
            'items' => 'nullable|array',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity' => $quantity,
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.reference_doc' => 'nullable|string|max:255',
            'items.*.company' => 'nullable|string|max:255',

            'waybill_entries' => 'nullable|array',
            'waybill_entries.*.item' => 'nullable|string|max:255|required_without:waybill_entries.*.description',
            'waybill_entries.*.description' => 'nullable|string|max:255',
            'waybill_entries.*.quantity' => $quantity,
            'waybill_entries.*.units' => 'nullable|string|max:50',
            'waybill_entries.*.company' => 'nullable|string|max:255',
            'waybill_entries.*.way_bill_number' => 'nullable|string|max:100',
            'waybill_entries.*.remarks' => 'nullable|string',
            'waybill_entries.*.from' => 'nullable|string|max:255',
            'waybill_entries.*.destination' => 'nullable|string|max:255',
            'waybill_entries.*.departure_date' => 'nullable|date',
            'waybill_entries.*.arrival_date' => 'nullable|date',
            'waybill_entries.*.waybill_flow' => 'nullable|in:in,out',
        ];
    }

    public static function messages(): array
    {
        return [
            'items.*.description.required' => 'Goods line :position needs a description.',
            'items.*.quantity.required' => 'Goods line :position needs a quantity.',
            'items.*.quantity.gt' => 'The quantity on goods line :position must be more than 0.',
            'waybill_entries.*.item.required_without' => 'Way bill :position needs an item or a description.',
            'waybill_entries.*.quantity.required' => 'Way bill :position needs a quantity.',
            'waybill_entries.*.quantity.gt' => 'The quantity on way bill :position must be more than 0.',
        ];
    }

    /** Columns for goods_items, one row per line in the validated data. */
    public static function rows(array $validated): array
    {
        $items = array_map(fn (array $line) => [
            'description' => $line['description'],
            'quantity' => $line['quantity'],
            'unit' => $line['unit'] ?? 'pcs',
            'reference_doc' => $line['reference_doc'] ?? null,
            'company' => $line['company'] ?? null,
        ], $validated['items'] ?? []);

        $entries = array_map(fn (array $line) => [
            'description' => $line['description'] ?? $line['item'],
            'quantity' => $line['quantity'],
            'unit' => $line['units'] ?? 'pcs',
            'reference_doc' => $line['way_bill_number'] ?? null,
            'company' => $line['company'] ?? null,
            'way_bill_number' => $line['way_bill_number'] ?? null,
            'item' => $line['item'] ?? null,
            'remarks' => $line['remarks'] ?? null,
            'origin_location' => $line['from'] ?? null,
            'destination_location' => $line['destination'] ?? null,
            'departure_date' => $line['departure_date'] ?? null,
            'arrival_date' => $line['arrival_date'] ?? null,
            'waybill_flow' => $line['waybill_flow'] ?? 'in',
        ], $validated['waybill_entries'] ?? []);

        return [...array_values($items), ...array_values($entries)];
    }
}
