<?php

namespace App\Services\Operations;

use App\Models\Customer;
use App\Models\ProductCategory;
use App\Models\Sample;
use App\Models\SampleColor;
use App\Models\SampleSize;
use App\Models\Supplier;
use App\Support\XlsxReader;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns the lab's sample register (one sheet per brand, columns that differ a little from sheet to
 * sheet) into samples, one per line. Each line becomes one sample with one colour / size / quantity.
 *
 * Nothing on a line is lost: what has no field of its own (season, unit, product type, who brought
 * it, certification, colour codes, notes) goes into the remarks. A line is recognised by
 * `source` ("<label> · <sheet> row <n>"), so running it again adds only lines not imported yet.
 *
 * Missing brands become customers, missing suppliers, colours and sizes are added, so later samples
 * can pick them. Categories are the four that exist, chosen from the product type.
 */
class SampleSheetImportService
{
    /** Spellings on the sheet => supplier name in the software. */
    private const SUPPLIER_ALIASES = [
        'TRADEWELL' => 'TRADE WELL', 'MOTTOWAY' => 'MOTOWAY', 'ZETAX' => 'ZETA-X', 'ZB' => 'ZULFIQAR BROTHERS', 'VIVFY' => 'VIVIFY',
        'SOLEHRE' => 'SOLEHRE BROTHERS', 'KSNINTL' => 'KSN', 'COBIJAINDUSTRIES' => 'COBIJA', 'FAAZINTL' => 'FAAZ', 'ITTHAD' => 'ITTAHAD', 'FICOS' => 'FIRCOS',
    ];

    /** Brand spellings => one brand. */
    private const BRAND_ALIASES = ['SEVENTY DEGREES' => 'SEVENTY', 'SEVENTY DEGREE' => 'SEVENTY'];

    private const SIZE_ALIASES = ['LARGE' => 'L', 'LARGER' => 'L', 'L SIZE' => 'L', 'MEDIUM' => 'M', 'SMALL' => 'S', '2XL' => 'XXL', 'XXXL' => '3XL', '10ANS' => '10 ANS'];

    private const SIZE_PATTERN = '/^(\d{1,3}(R| SHORT| ANS)?|XS|S|M|L|XL|XXL|[3-5]XL|S\/M|M\/L|L\/XL|XL\/XXL|XS-S|M REG|M SHORT)$/';

    /** Section rows on the IXON sheet ("PANTS", "GLOVES" ...) set the product type of the lines under them. */
    private const SECTIONS = ['PANTS', 'SHIRTS', 'JACKETS', 'GLOVES', 'PROTECTORS', 'SLIDERS'];

    private array $categories = [];

    private array $customers = [];

    private array $suppliers = [];

    private array $colors = [];

    private array $sizes = [];

    /** Names that would be (dry run) or were added. */
    public array $added = ['customers' => [], 'suppliers' => [], 'colors' => [], 'sizes' => []];

    public function __construct(private string $label, private string $fallbackDate) {}

    /**
     * Reads the workbook into lines ready to save.
     *
     * @return array{lines: array<int, array>, skipped: array<int, string>}
     */
    public function read(string $path): array
    {
        $lines = [];
        $skipped = [];
        foreach (XlsxReader::read($path) as $sheet => $rows) {
            $header = null;
            $section = null;
            foreach ($rows as $n => $cells) {
                $cells = array_map(fn ($v) => trim(preg_replace('/\s+/u', ' ', $v)), $cells);
                if ($header === null) {
                    if (in_array('SAMPLE SIZE', array_map('strtoupper', $cells), true)) {
                        $header = $this->header($cells);
                    }

                    continue;
                }
                $get = fn (string $h) => isset($header[$h]) ? ($cells[$header[$h]] ?? '') : '';

                $article = $get('ARTICLE');
                $name = $get('NAME');
                $reference = $get('REFERENCE');
                if (strtoupper($article) === 'ARTICLE' || strtoupper($name) === 'NAME') {
                    continue; // a repeated header row
                }
                $type = $get('PRODUCT TYPE');
                if ($article === '' && $name === '' && $reference === '' && in_array($type, ['', '-'], true)) {
                    $first = strtoupper((string) reset($cells));
                    if (in_array($first, self::SECTIONS, true)) {
                        $section = $first;
                    } elseif (count($cells) > 1 || ! is_numeric($first)) {
                        $skipped[] = "{$sheet} row {$n}: no article or name (".implode(' | ', array_slice($cells, 0, 6)).')';
                    }

                    continue;
                }
                $lines[] = $this->line(trim($sheet), $n, $cells, $header, $get, $section);
            }
        }

        return ['lines' => $lines, 'skipped' => $skipped];
    }

    /** Column name => index; the first column wins when a name repeats (the second DATE is a movement date). */
    private function header(array $cells): array
    {
        $map = [];
        foreach ($cells as $i => $label) {
            $key = strtoupper($label);
            if (str_starts_with($key, 'SEALED')) {
                $key = 'SEAL';
            }
            $key = ['BLUE SEAL #' => 'SEAL', 'PIECE / PAIR / SWATCH' => 'UNIT'][$key] ?? $key;
            $map[$key] ??= $i;
        }

        return $map;
    }

    private function line(string $sheet, int $n, array $cells, array $header, callable $get, ?string $section): array
    {
        $notes = [];
        $ixon = isset($header['REFERENCE']);

        $article = $get('ARTICLE');
        $color = $get('COLOR');
        $size = $get('SAMPLE SIZE');
        $unit = $get('UNIT');
        $qty = $get('QTY');
        $type = $get('PRODUCT TYPE');
        $supplier = $get('SUPPLIER');
        $received = $get('RECEIVED BY');

        // A block on the MODEKA sheet sits one column to the right of its headings
        // (article code under COLOR, colour under SIZE, ... quantity under PRODUCT TYPE).
        if (! $ixon && $qty !== '' && ! preg_match('/\d/', $qty) && is_numeric($type)) {
            [$article, $color, $size, $unit, $qty, $type, $supplier] =
                [trim($article.' '.$color), $size, $unit, $qty, $type, $supplier, ''];
        }

        if ($ixon) {
            $productName = $get('NAME') ?: $get('REFERENCE');
            $articleCode = $get('REFERENCE') ?: null;
            $type = $section ? ucfirst(strtolower($section)) : '';
            $qty = $cells[($header['UNIT'] ?? 8) + 1] ?? '1'; // the unnamed column after PIECE / PAIR / SWATCH
            if ($season = $cells[0] ?? $cells[1] ?? null) {
                $notes[] = 'Season: '.$season;
            }
            // "3004 NAVY", "1001: BLACK", ": BLACK": the code goes to the remarks, the colour stays.
            if (preg_match('/^(\d{3,5})?\s*:?\s*(\D.*)$/', $color, $m)) {
                if ($m[1] !== '') {
                    $notes[] = 'Colour code: '.$m[1];
                }
                $color = $m[2];
            }
        }

        $brand = strtoupper($get('BRAND') ?: trim(preg_split('/\s*-\s*|\s+SAMPLES?$/i', $sheet)[0]));
        $brand = self::BRAND_ALIASES[$brand] ?? $brand;
        if (! $ixon) {
            // No article on the line: name it after the brand and what it is ("HOLYFREEDOM JACKET").
            $productName = $article !== '' ? $article : trim($brand.' '.$type);
            $articleCode = null;
        }

        // Size: a real size goes to the variation; anything else (swatch, panel, a colour) to the remarks.
        $sizeKey = strtoupper($size);
        $sizeKey = self::SIZE_ALIASES[str_replace(' ', '', $sizeKey)] ?? self::SIZE_ALIASES[$sizeKey] ?? $sizeKey;
        if ($size !== '' && ! preg_match(self::SIZE_PATTERN, $sizeKey)) {
            if (! in_array($size, ['-', '.'], true)) {
                $notes[] = 'Size on sheet: '.$size;
            }
            $sizeKey = '';
        }

        $color = preg_replace(['/\s*\/\s*/', '/\s*,\s*/'], ['/', ', '], trim($color, " :,"));
        if (in_array($color, ['-', '.'], true)) {
            $color = '';
        }

        preg_match_all('/\d+/', $qty, $m);
        $quantity = max(1, array_sum(array_map('intval', $m[0])));

        $reference = null;
        foreach ([$get('SOURCE'), $received] as $text) {
            $up = strtoupper($text);
            $reference ??= match (true) {
                str_contains($up, 'GOLD') => 'Gold Seal',
                str_contains($up, 'SILVER') => 'Silver Seal',
                str_contains($up, 'RED SEAL') => 'Red Seal',
                str_contains($up, 'SHIPMENT') => 'From Shipment',
                default => null,
            };
        }

        if ($type !== '') {
            $notes[] = 'Type: '.$type;
        }
        if ($unit !== '' && $unit !== '-') {
            $notes[] = 'Unit: '.strtolower($unit);
        }
        if (preg_match('/^\d+$/', $supplier)) {
            $notes[] = 'Supplier code: '.$supplier;
            $supplier = '';
        }
        if ($received !== '' && $received !== '-') {
            $notes[] = 'Received from: '.$received;
        }
        if (($source = $get('SOURCE')) !== '') {
            $notes[] = 'Source: '.$source;
        }
        if (($cert = $get('CERTIFIED')) !== '' && ! in_array($cert, ['-', '.'], true)) {
            $notes[] = 'Certification: '.$cert;
        }
        // Text in columns without a heading (a note someone typed beside the line).
        foreach ($cells as $i => $value) {
            if (! in_array($i, $header, true) && ! ($ixon && $i === ($header['UNIT'] ?? 8) + 1) && strlen($value) > 3 && ! is_numeric($value)) {
                $notes[] = $value;
            }
        }

        [$date, $dateNote] = $this->date($get('DATE'));
        if ($dateNote) {
            $notes[] = $dateNote;
        }

        return [
            'source' => "{$this->label} · {$sheet} row {$n}",
            'brand' => $brand,
            'product_name' => mb_substr($productName, 0, 255),
            'article' => $articleCode,
            'category' => $this->categoryFor($type ?: $productName),
            'supplier' => in_array(strtoupper($supplier), ['', '-', $brand], true) || str_starts_with(strtoupper($supplier), 'SEVENTY') ? null : $supplier,
            'color' => $color !== '' ? ucwords(strtolower($color), ' /-,(') : null,
            'size' => $sizeKey !== '' ? $sizeKey : null,
            'quantity' => $quantity,
            'company_stripe_number' => $get('SEAL') ?: null,
            'customer_stripe_number' => $get('CUSTOMER SEAL') ?: null,
            'rack' => $get('RACK') ?: null,
            'position' => $get('POSITION') ?: null,
            'sample_reference' => $reference,
            'receive_date' => $date,
            'remarks' => $notes ? implode("\n", $notes) : null,
        ];
    }

    /** Excel day number or m/d/Y; a missing or impossible date becomes the sheet's own date, noted. */
    private function date(string $value): array
    {
        $date = null;
        if (is_numeric($value) && $value > 30000 && $value < 60000) {
            $date = Carbon::create(1899, 12, 30)->addDays((int) $value);
        } elseif (preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $value)) {
            $date = Carbon::createFromFormat('!m/d/Y', $value);
        }
        if ($date && $date->year >= 2015 && $date->lte(now())) {
            return [$date->toDateString(), null];
        }
        $fallback = Carbon::parse($this->fallbackDate);

        return [$fallback->toDateString(), $value === ''
            ? 'Receive date not on the sheet: set to the sheet\'s date ('.$fallback->format('d M Y').')'
            : "Receive date on the sheet was \"{$value}\": set to the sheet's date (".$fallback->format('d M Y').')'];
    }

    private function categoryFor(string $text): string
    {
        $t = strtoupper($text);

        return match (true) {
            str_contains($t, 'GLOVE') => 'GLOVES',
            (bool) preg_match('/SHOE|BOOT|SNEAKER|SENAKER/', $t) => 'BOOTS',
            (bool) preg_match('/JACKET|JKT|PANT|TROUSER|SHIRT|JEANS|JENAS|HOODIE|COAT|VEST|SUIT|LEGING|LEGGING|BASELAYER|GAMBESON|APRON/', $t) => 'GARMENTS',
            default => 'ACCESSORIES',
        };
    }

    /**
     * Saves the lines not imported yet. With $commit false nothing is written: the counts and the
     * lists of what would be added are still filled in.
     *
     * @return array{created: int, existing: int}
     */
    public function save(array $lines, bool $commit): array
    {
        $this->loadMasters();
        $created = 0;
        $existing = 0;
        $done = Sample::withTrashed()->where('source', 'like', $this->label.' · %')->pluck('source')->flip();

        $run = function () use ($lines, $commit, $done, &$created, &$existing) {
            foreach ($lines as $line) {
                if (isset($done[$line['source']])) {
                    $existing++;

                    continue;
                }
                $customerId = $this->customerId($line['brand'], $commit);
                $supplierId = $line['supplier'] ? $this->supplierId($line['supplier'], $commit) : null;
                $colorId = $line['color'] ? $this->masterId('colors', SampleColor::class, $line['color'], $commit) : null;
                $sizeId = $line['size'] ? $this->masterId('sizes', SampleSize::class, $line['size'], $commit) : null;
                $created++;
                if (! $commit) {
                    continue;
                }
                $sample = Sample::create([
                    'sample_code' => 'SMP-'.now()->year.'-'.str_pad((string) ((Sample::withTrashed()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
                    'category_id' => $this->categories[$line['category']] ?? null,
                    'customer_id' => $customerId,
                    'supplier_id' => $supplierId,
                    'product_name' => $line['product_name'],
                    'article' => $line['article'],
                    'sample_reference' => $line['sample_reference'],
                    'company_stripe_number' => $line['company_stripe_number'],
                    'customer_stripe_number' => $line['customer_stripe_number'],
                    'source' => $line['source'],
                    'rack' => $line['rack'],
                    'position' => $line['position'],
                    'receive_date' => $line['receive_date'],
                    'status' => 'Received',
                    'remarks' => $line['remarks'],
                ]);
                $sample->variations()->create(['color_id' => $colorId, 'size_id' => $sizeId, 'quantity' => $line['quantity']]);
            }
        };
        $commit ? DB::transaction($run) : $run();

        return ['created' => $created, 'existing' => $existing];
    }

    private function loadMasters(): void
    {
        $key = fn ($s) => preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
        $this->categories = ProductCategory::pluck('id', 'category_name')
            ->mapWithKeys(fn ($id, $name) => [explode(' ', strtoupper($name))[0] => $id])->all();
        foreach (Customer::get(['id', 'customer_name', 'brand']) as $c) {
            $this->customers[$key($c->brand ?: $c->customer_name)] ??= $c->id;
        }
        $this->suppliers = Supplier::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [$key($name) => $id])->all();
        $this->colors = SampleColor::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [strtoupper($name) => $id])->all();
        $this->sizes = SampleSize::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [strtoupper($name) => $id])->all();
    }

    private function customerId(string $brand, bool $commit): ?int
    {
        $k = preg_replace('/[^A-Z0-9]/', '', $brand);
        if (! array_key_exists($k, $this->customers)) {
            $this->added['customers'][] = $brand;
            $this->customers[$k] = $commit
                ? Customer::create(['customer_name' => ucwords(strtolower($brand)), 'brand' => $brand, 'contact_person' => '—', 'status' => true])->id
                : null;
        }

        return $this->customers[$k];
    }

    private function supplierId(string $name, bool $commit): ?int
    {
        $k = preg_replace('/[^A-Z0-9]/', '', strtoupper($name));
        $k = preg_replace('/[^A-Z0-9]/', '', self::SUPPLIER_ALIASES[$k] ?? $k);
        if (! array_key_exists($k, $this->suppliers)) {
            $this->added['suppliers'][] = strtoupper($name);
            $this->suppliers[$k] = $commit ? Supplier::create(['name' => strtoupper($name), 'is_factory' => true, 'status' => true])->id : null;
        }

        return $this->suppliers[$k];
    }

    private function masterId(string $list, string $model, string $name, bool $commit): ?int
    {
        $k = strtoupper($name);
        if (! array_key_exists($k, $this->{$list})) {
            $this->added[$list][] = $name;
            $this->{$list}[$k] = $commit ? $model::create(['name' => $name])->id : null;
        }

        return $this->{$list}[$k];
    }
}
