<?php

namespace App\Console\Commands;

use App\Services\Operations\SampleSheetImportService;
use Illuminate\Console\Command;

/**
 * Imports the lab's sample register (.xlsx, one sheet per brand). A dry run by default: it shows what
 * would be added; --commit writes it. Running it again adds only lines not imported yet.
 */
class ImportSampleSheet extends Command
{
    protected $signature = 'samples:import
        {file? : The .xlsx file (default: the sheet in public/)}
        {--label=Sample sheet 18-12-2026 : Name this import is recorded under, in each sample\'s source}
        {--date=2026-12-18 : Receive date for lines without one}
        {--commit : Write the samples (without it nothing is saved)}';

    protected $description = 'Import samples from the lab\'s sample register spreadsheet';

    public function handle(): int
    {
        $file = $this->argument('file') ?? public_path('Updated sample sheet 18-12-2026.xlsx');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $import = new SampleSheetImportService($this->option('label'), $this->option('date'));
        ['lines' => $lines, 'skipped' => $skipped] = $import->read($file);
        $commit = (bool) $this->option('commit');
        $result = $import->save($lines, $commit);

        $bySheet = collect($lines)->countBy(fn ($l) => explode(' row ', explode(' · ', $l['source'])[1])[0]);
        $this->table(['Sheet', 'Lines'], $bySheet->map(fn ($n, $s) => [$s, $n])->values());
        $this->line(($commit ? 'Created' : 'Would create').": {$result['created']} samples; already imported: {$result['existing']}.");
        foreach ($import->added as $what => $names) {
            if ($names) {
                $this->line(($commit ? 'Added ' : 'Would add ').count($names)." {$what}: ".implode(', ', $names));
            }
        }
        if ($skipped) {
            $this->warn(count($skipped).' rows skipped:');
            foreach ($skipped as $s) {
                $this->line('  '.$s);
            }
        }
        if (! $commit) {
            $this->info('Dry run: nothing was saved. Add --commit to import.');
        }

        return self::SUCCESS;
    }
}
