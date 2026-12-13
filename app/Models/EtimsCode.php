<?php

namespace App\Models;

use App\Models\Concerns\HasStringId;
use Illuminate\Database\Eloquent\Model;

class EtimsCode extends Model
{
    use HasStringId;

    protected $guarded = ['id'];

    /** Code classes used by RESLA (OSCU spec §4). */
    public const TAX_TYPE = '04', NATION = '05', PAYMENT = '07', QTY_UNIT = '10', STOCK_IO = '12', PKG_UNIT = '17', PRODUCT_TYPE = '24', CREDIT_REASON = '32';

    /** Built-in fallbacks (spec §4) until "Sync code lists" has run. */
    public const DEFAULTS = [
        '04' => ['A' => 'A-Exempt', 'B' => 'B-16.00%', 'C' => 'C-0%', 'D' => 'D-Non-VAT', 'E' => 'E-8%'],
        '24' => ['1' => 'Raw material', '2' => 'Finished product', '3' => 'Service (no stock)'],
        '17' => ['NT' => 'Net', 'BG' => 'Bag', 'BX' => 'Box', 'CT' => 'Carton', 'BE' => 'Bundle', 'CA' => 'Can', 'DR' => 'Drum', 'JY' => 'Jerry can', 'PI' => 'Pipe', 'RO' => 'Roll', 'OU' => 'Non-exterior packaging', 'GT' => 'Extra countable item'],
        '10' => ['U' => 'Pieces/item', 'PR' => 'Pair', '4B' => 'Pair', 'SET' => 'Set', 'KG' => 'Kilogram', 'LTR' => 'Litre', 'L' => 'Litre', 'MTR' => 'Metre', 'M' => 'Metre', 'BX' => 'Box', 'PA' => 'Packet', 'DZ' => 'Dozen', 'NO' => 'Number', 'TU' => 'Tube', 'RL' => 'Reel'],
        '05' => ['KE' => 'Kenya', 'JP' => 'Japan', 'CN' => 'China', 'IN' => 'India', 'TH' => 'Thailand', 'AE' => 'United Arab Emirates', 'ZA' => 'South Africa', 'DE' => 'Germany', 'US' => 'United States', 'GB' => 'Great Britain', 'TZ' => 'Tanzania', 'UG' => 'Uganda'],
        '07' => ['01' => 'Cash', '02' => 'Credit', '03' => 'Cash/credit', '04' => 'Bank cheque', '05' => 'Debit & credit card', '06' => 'Mobile money', '07' => 'Other'],
        '32' => ['01' => 'Missing quantity', '02' => 'Missing data', '03' => 'Damaged', '04' => 'Wasted', '05' => 'Raw material shortage', '06' => 'Refund'],
    ];

    /** code => name for a class: synced values when present, else the built-in list. */
    public static function options(string $cls): array
    {
        $synced = static::where('cd_cls', $cls)->where('use_yn', true)->orderBy('srt_ord')->orderBy('cd')->pluck('cd_nm', 'cd')->all();

        return $synced ?: (self::DEFAULTS[$cls] ?? []);
    }

    /** Tax rates per type A–E from class 04 (userDfnCd1), falling back to the Kenyan rates. */
    public static function taxRates(): array
    {
        $rates = ['A' => 0.0, 'B' => 16.0, 'C' => 0.0, 'D' => 0.0, 'E' => 8.0];
        foreach (static::where('cd_cls', self::TAX_TYPE)->get(['cd', 'user_dfn_cd1']) as $c) {
            if (isset($rates[$c->cd]) && is_numeric($c->user_dfn_cd1)) {
                $rates[$c->cd] = (float) $c->user_dfn_cd1;
            }
        }

        return $rates;
    }
}
