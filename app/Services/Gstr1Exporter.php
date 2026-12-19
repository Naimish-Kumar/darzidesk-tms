<?php

namespace App\Services;

use App\Models\Invoice;
use Carbon\Carbon;

/**
 * GSTR-1 data for one shop and one month, in the GST portal offline tool's CSV layouts.
 * Only invoices that carry a GST snapshot (issued while the shop had a GSTIN) are included.
 */
class Gstr1Exporter
{
    public const SECTIONS = ['b2b', 'b2cl', 'b2cs', 'hsn'];

    /** Unregistered inter-state invoices above this value go to B2CL instead of B2CS. */
    public const B2CL_THRESHOLD = 100000;

    public const HEADERS = [
        'b2b' => ['GSTIN/UIN of Recipient', 'Receiver Name', 'Invoice Number', 'Invoice date', 'Invoice Value', 'Place Of Supply', 'Reverse Charge', 'Applicable % of Tax Rate', 'Invoice Type', 'E-Commerce GSTIN', 'Rate', 'Taxable Value', 'Cess Amount'],
        'b2cl' => ['Invoice Number', 'Invoice date', 'Invoice Value', 'Place Of Supply', 'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN'],
        'b2cs' => ['Type', 'Place Of Supply', 'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN'],
        'hsn' => ['HSN', 'Description', 'UQC', 'Total Quantity', 'Total Value', 'Rate', 'Taxable Value', 'Integrated Tax Amount', 'Central Tax Amount', 'State/UT Tax Amount', 'Cess Amount'],
    ];

    private int $shopId;
    private Carbon $from;
    private Carbon $to;
    private string $numberPrefix;

    public function __construct(int $shopId, string $month, string $numberPrefix = 'INV-')
    {
        $this->shopId = $shopId;
        $this->from = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $this->to = $this->from->copy()->endOfMonth();
        $this->numberPrefix = $numberPrefix;
    }

    public static function isValidMonth(?string $month): bool
    {
        if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return false;
        }

        return true;
    }

    /** @return array{headers: string[], rows: array<int, array<string, mixed>>} */
    public function section(string $section): array
    {
        $rows = match ($section) {
            'b2b' => $this->b2b(),
            'b2cl' => $this->b2cl(),
            'b2cs' => $this->b2cs(),
            'hsn' => $this->hsn(),
        };

        return ['headers' => self::HEADERS[$section], 'rows' => $rows];
    }

    public function csv(string $section): string
    {
        $data = $this->section($section);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $data['headers']);
        foreach ($data['rows'] as $row) {
            fputcsv($out, array_map(fn ($h) => $row[$h] ?? '', $data['headers']));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    // ------------------------------------------------------------------ data

    /** Per invoice: lines with rate, taxable value and the CGST/SGST/IGST split. */
    private function invoices(): array
    {
        $invoices = Invoice::withoutGlobalScopes()
            ->with(['items.clothTypes', 'customers'])
            ->where('parent_id', $this->shopId)
            ->whereNotNull('supplier_gstin')
            ->whereBetween('invoice_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->orderBy('invoice_date')
            ->orderBy('invoice_id')
            ->get();

        $result = [];
        foreach ($invoices as $invoice) {
            $supplierState = GstCalculator::stateFromGstin($invoice->supplier_gstin);
            $inter = GstCalculator::isInterState($supplierState, $invoice->place_of_supply);
            $lines = [];
            $value = 0.0;
            foreach ($invoice->items as $item) {
                $taxable = (float) $item->amount * (float) $item->quantity;
                $rate = GstCalculator::lineRate($item);
                $tax = $taxable * $rate / 100;
                $value += $taxable + $tax;
                $lines[] = [
                    'hsn' => $item->hsn_sac ?: GstCalculator::lineHsn($item),
                    'description' => optional($item->clothTypes)->title ?: ($item->note ?: 'Tailoring Service'),
                    'quantity' => (float) $item->quantity,
                    'rate' => round($rate, 2),
                    'taxable' => $taxable,
                    'tax' => $tax,
                    'split' => GstCalculator::split($tax, $inter),
                ];
            }
            $result[] = [
                'invoice' => $invoice,
                'number' => $this->numberPrefix . $invoice->invoice_id,
                'date' => Carbon::parse($invoice->invoice_date)->format('d-M-Y'),
                'value' => round($value, 2),
                'pos' => GstCalculator::stateLabel($invoice->place_of_supply),
                'inter' => $inter,
                'b2b' => !empty($invoice->customer_gstin),
                'lines' => $lines,
            ];
        }

        return $result;
    }

    private function byRate(array $lines): array
    {
        $rates = [];
        foreach ($lines as $line) {
            $key = number_format($line['rate'], 2, '.', '');
            $rates[$key] = ($rates[$key] ?? 0) + $line['taxable'];
        }

        return $rates;
    }

    private function isB2cl(array $inv): bool
    {
        return !$inv['b2b'] && $inv['inter'] && $inv['value'] > self::B2CL_THRESHOLD;
    }

    private function b2b(): array
    {
        $rows = [];
        foreach ($this->invoices() as $inv) {
            if (!$inv['b2b']) {
                continue;
            }
            foreach ($this->byRate($inv['lines']) as $rate => $taxable) {
                $rows[] = [
                    'GSTIN/UIN of Recipient' => $inv['invoice']->customer_gstin,
                    'Receiver Name' => optional($inv['invoice']->customers)->name ?? '',
                    'Invoice Number' => $inv['number'],
                    'Invoice date' => $inv['date'],
                    'Invoice Value' => self::money($inv['value']),
                    'Place Of Supply' => $inv['pos'],
                    'Reverse Charge' => 'N',
                    'Applicable % of Tax Rate' => '',
                    'Invoice Type' => 'Regular B2B',
                    'E-Commerce GSTIN' => '',
                    'Rate' => self::rate($rate),
                    'Taxable Value' => self::money($taxable),
                    'Cess Amount' => '0.00',
                ];
            }
        }

        return $rows;
    }

    private function b2cl(): array
    {
        $rows = [];
        foreach ($this->invoices() as $inv) {
            if (!$this->isB2cl($inv)) {
                continue;
            }
            foreach ($this->byRate($inv['lines']) as $rate => $taxable) {
                $rows[] = [
                    'Invoice Number' => $inv['number'],
                    'Invoice date' => $inv['date'],
                    'Invoice Value' => self::money($inv['value']),
                    'Place Of Supply' => $inv['pos'],
                    'Applicable % of Tax Rate' => '',
                    'Rate' => self::rate($rate),
                    'Taxable Value' => self::money($taxable),
                    'Cess Amount' => '0.00',
                    'E-Commerce GSTIN' => '',
                ];
            }
        }

        return $rows;
    }

    private function b2cs(): array
    {
        $groups = [];
        foreach ($this->invoices() as $inv) {
            if ($inv['b2b'] || $this->isB2cl($inv)) {
                continue;
            }
            foreach ($this->byRate($inv['lines']) as $rate => $taxable) {
                $key = $inv['pos'] . '|' . $rate;
                $groups[$key] = $groups[$key] ?? ['pos' => $inv['pos'], 'rate' => $rate, 'taxable' => 0.0];
                $groups[$key]['taxable'] += $taxable;
            }
        }
        ksort($groups);

        return array_values(array_map(fn ($g) => [
            'Type' => 'OE',
            'Place Of Supply' => $g['pos'],
            'Applicable % of Tax Rate' => '',
            'Rate' => self::rate($g['rate']),
            'Taxable Value' => self::money($g['taxable']),
            'Cess Amount' => '0.00',
            'E-Commerce GSTIN' => '',
        ], $groups));
    }

    private function hsn(): array
    {
        $groups = [];
        foreach ($this->invoices() as $inv) {
            foreach ($inv['lines'] as $line) {
                $hsn = (string) ($line['hsn'] ?? '');
                $rate = number_format($line['rate'], 2, '.', '');
                $key = $hsn . '|' . $rate;
                $groups[$key] = $groups[$key] ?? [
                    'hsn' => $hsn, 'description' => $line['description'], 'rate' => $rate,
                    'qty' => 0.0, 'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0,
                ];
                $groups[$key]['qty'] += $line['quantity'];
                $groups[$key]['taxable'] += $line['taxable'];
                $groups[$key]['igst'] += $line['split']['igst'];
                $groups[$key]['cgst'] += $line['split']['cgst'];
                $groups[$key]['sgst'] += $line['split']['sgst'];
            }
        }
        ksort($groups);

        return array_values(array_map(function ($g) {
            $tax = $g['igst'] + $g['cgst'] + $g['sgst'];

            return [
                'HSN' => $g['hsn'],
                'Description' => $g['description'],
                // Services (SAC, chapter 99) have no unit of quantity.
                'UQC' => str_starts_with($g['hsn'], '99') ? 'NA' : 'NOS-NUMBERS',
                'Total Quantity' => self::number($g['qty']),
                'Total Value' => self::money($g['taxable'] + $tax),
                'Rate' => self::rate($g['rate']),
                'Taxable Value' => self::money($g['taxable']),
                'Integrated Tax Amount' => self::money($g['igst']),
                'Central Tax Amount' => self::money($g['cgst']),
                'State/UT Tax Amount' => self::money($g['sgst']),
                'Cess Amount' => '0.00',
            ];
        }, $groups));
    }

    private static function money($v): string
    {
        return number_format(round((float) $v, 2), 2, '.', '');
    }

    private static function rate($v): string
    {
        $v = round((float) $v, 2);

        return floor($v) == $v ? (string) (int) $v : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    private static function number($v): string
    {
        $v = round((float) $v, 2);

        return floor($v) == $v ? (string) (int) $v : number_format($v, 2, '.', '');
    }
}
