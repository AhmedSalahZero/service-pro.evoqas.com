<?php

namespace App\Services\Pricing;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Builds the Excel file of one price calculation.
 * It only lays out figures it is given - the price itself is always worked out
 * by PricingEngine, never here.
 *
 * $d = [
 *   'company'  => string, 'currency' => string,
 *   'header'   => [name, calc_date, service_category_name, service_item_name, business_unit_name,
 *                  service_nature, delivery_days, working_days_per_month, use_freelancer,
 *                  corporate_tax_pct, net_profit_pct, vat_pct, price_sensitivity_pct, pricing_plan_name],
 *   'lines'    => [[line_group,label,quantity,unit_cost,pct_of_price,fixed_cost], ...],
 *   'results'  => [... PricingEngine results ...],
 *   'converted'=> null | [currency, rate, price_ex_vat, ... ],
 * ]
 */
class PricingWorkbook
{
    private const NAVY = '0C447C';
    private const GOLD = 'BA7517';
    private const SOFT = 'EAF2FA';
    private const LINE = 'C2D9E8';
    private const MONEY = '#,##0.00';

    private const GROUP_COLOURS = [
        'manpower' => '2563EB', 'other_variable' => '7C3AED', 'freelancer' => '0891B2',
        'other_direct' => 'F59E0B', 'sales_marketing' => '16A34A', 'general' => '64748B',
    ];

    public static function build(array $d): Spreadsheet
    {
        $h  = $d['header'];
        $r  = $d['results'];
        $wb = new Spreadsheet();
        $ws = $wb->getActiveSheet();
        $ws->setTitle('Price Calculation');
        $ws->setShowGridlines(false);
        foreach (['A' => 38, 'B' => 14, 'C' => 16, 'D' => 14, 'E' => 18] as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }

        $row = 1;
        $ws->mergeCells("A{$row}:E{$row}");
        $ws->setCellValue("A{$row}", 'ZAVERO — PRICE CALCULATION');
        $ws->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $ws->getRowDimension($row)->setRowHeight(28);
        $row += 2;

        // ── Details ──────────────────────────────────────────────────
        $nature = ['retainer' => 'Retainer', 'job_order' => 'Job order'][$h['service_nature'] ?? ''] ?? '';
        $details = [
            ['Company', $d['company']],
            ['Calculator', $h['name'] ?? ''],
            ['Date', $h['calc_date'] ?? ''],
            ['Pricing plan', $h['pricing_plan_name'] ?? ''],
            ['Service category', $h['service_category_name'] ?? ''],
            ['Service item', $h['service_item_name'] ?? ''],
            ['Business unit', $h['business_unit_name'] ?? ''],
            ['Service nature', $nature],
            ['Delivery days', (float) $h['delivery_days']],
            ['Working days per month', (float) ($h['working_days_per_month'] ?? 22)],
            ['Currency', $d['currency']],
        ];
        foreach ($details as [$label, $value]) {
            self::labelValue($ws, $row, $label, $value);
            $row++;
        }
        $row++;

        // ── Costs, one block per cost type ───────────────────────────
        $groups = PricingEngine::GROUPS;
        foreach ($groups as $key => $title) {
            $lines = array_values(array_filter($d['lines'], fn ($l) => $l['line_group'] === $key));
            if (! $lines) {
                continue;
            }
            $colour = self::GROUP_COLOURS[$key] ?? self::GOLD;
            $isDays = $key === 'manpower';

            $ws->mergeCells("A{$row}:E{$row}");
            $ws->setCellValue("A{$row}", $title);
            $ws->getStyle("A{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $colour]],
            ]);
            $row++;

            foreach (['Name', $isDays ? 'Days' : 'Qty', $isDays ? 'Cost / day' : 'Unit cost', '% of price', 'Fixed cost'] as $i => $head) {
                $ws->setCellValue(chr(65 + $i) . $row, $head);
            }
            $ws->getStyle("A{$row}:E{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => self::NAVY]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::SOFT]],
            ]);
            $ws->getStyle("B{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $row++;

            $first = $row;
            foreach ($lines as $l) {
                // text is always stored as text, so a label starting with "=" can never become a formula
                $ws->setCellValueExplicit("A{$row}", (string) $l['label'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValue("B{$row}", (float) $l['quantity']);
                $ws->setCellValue("C{$row}", (float) $l['unit_cost']);
                if (! $isDays) {
                    $ws->setCellValue("D{$row}", (float) $l['pct_of_price']);
                }
                $ws->setCellValue("E{$row}", (float) $l['fixed_cost']);
                $row++;
            }
            $ws->getStyle("B{$first}:C{$row}")->getNumberFormat()->setFormatCode(self::MONEY);
            $ws->getStyle("D{$first}:D{$row}")->getNumberFormat()->setFormatCode('0.00"%"');
            $ws->getStyle("E{$first}:E{$row}")->getNumberFormat()->setFormatCode(self::MONEY);

            $ws->setCellValue("A{$row}", 'Subtotal');
            $ws->setCellValue("E{$row}", array_sum(array_map(fn ($l) => (float) $l['fixed_cost'], $lines)));
            $ws->getStyle("A{$row}:E{$row}")->applyFromArray([
                'font' => ['bold' => true],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::LINE]]],
            ]);
            $ws->getStyle("E{$row}")->getNumberFormat()->setFormatCode(self::MONEY);
            $row += 2;
        }

        // ── Targets ──────────────────────────────────────────────────
        self::section($ws, $row, 'Targets and tax');
        $row++;
        foreach ([
            ['Corporate tax %', $h['corporate_tax_pct'] ?? 0],
            ['Net profit target %', $h['net_profit_pct'] ?? 0],
            ['VAT %', $h['vat_pct'] ?? 0],
            ['Price change tested %', $h['price_sensitivity_pct'] ?? 0],
        ] as [$label, $v]) {
            self::labelValue($ws, $row, $label, (float) $v, '0.00"%"');
            $row++;
        }
        $row++;

        // ── Result ───────────────────────────────────────────────────
        self::section($ws, $row, 'Recommended price (' . $d['currency'] . ')');
        $row++;
        foreach ([
            ['Total fixed cost', 'total_fixed_cost', false],
            ['Price without VAT', 'price_ex_vat', true],
            ['Price with VAT', 'price_inc_vat', true],
            ['Price per day (no VAT)', 'price_per_day_ex_vat', false],
            ['Price per day (with VAT)', 'price_per_day_inc_vat', false],
            ['Net profit', 'net_profit', false],
            ['Net profit per day', 'net_profit_per_day', false],
        ] as [$label, $k, $strong]) {
            self::labelValue($ws, $row, $label, (float) $r[$k], self::MONEY, $strong);
            $row++;
        }
        $row++;

        self::section($ws, $row, 'If the price changes by ' . rtrim(rtrim(number_format((float) ($h['price_sensitivity_pct'] ?? 0), 2, '.', ''), '0'), '.') . '%');
        $row++;
        foreach ([
            ['Price without VAT', 'sens_price_ex_vat'], ['Price with VAT', 'sens_price_inc_vat'],
            ['Price per day (no VAT)', 'sens_price_per_day_ex_vat'], ['Net profit', 'sens_net_profit'],
            ['Net profit per day', 'sens_net_profit_per_day'],
        ] as [$label, $k]) {
            self::labelValue($ws, $row, $label, (float) $r[$k], self::MONEY);
            $row++;
        }
        self::labelValue($ws, $row, 'Net profit % of price', (float) $r['sens_net_profit_pct'], '0.00"%"');
        $row += 2;

        // ── Other currency ───────────────────────────────────────────
        if (! empty($d['converted'])) {
            $c = $d['converted'];
            self::section($ws, $row, "In {$c['currency']} (1 {$c['currency']} = " . rtrim(rtrim(number_format((float) $c['rate'], 6, '.', ''), '0'), '.') . " {$d['currency']})");
            $row++;
            foreach ([
                ['Price without VAT', 'price_ex_vat'], ['Price with VAT', 'price_inc_vat'],
                ['Price per day (no VAT)', 'price_per_day_ex_vat'], ['Price per day (with VAT)', 'price_per_day_inc_vat'],
                ['Net profit', 'net_profit'],
            ] as [$label, $k]) {
                self::labelValue($ws, $row, $label, (float) $c[$k], self::MONEY);
                $row++;
            }
        }

        return $wb;
    }

    private static function section($ws, int $row, string $title): void
    {
        $ws->mergeCells("A{$row}:E{$row}");
        $ws->setCellValue("A{$row}", $title);
        $ws->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::GOLD]],
        ]);
    }

    private static function labelValue($ws, int $row, string $label, $value, ?string $format = null, bool $strong = false): void
    {
        $ws->setCellValue("A{$row}", $label);
        $ws->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::NAVY]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::SOFT]],
        ]);
        if (is_float($value) || is_int($value)) {
            $ws->setCellValueExplicit("B{$row}", $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
            $ws->getStyle("B{$row}")->getNumberFormat()->setFormatCode($format ?? NumberFormat::FORMAT_GENERAL);
            $ws->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        } else {
            $ws->setCellValueExplicit("B{$row}", (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        if ($strong) {
            $ws->getStyle("A{$row}:B{$row}")->getFont()->setBold(true)->getColor()->setRGB(self::GOLD);
        }
    }
}
