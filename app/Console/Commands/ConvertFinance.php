<?php

namespace App\Console\Commands;

use App\Exceptions\AccountingException;
use App\Services\Conversion\ConversionComparison;
use App\Services\Conversion\ConversionLog;
use App\Services\Conversion\LegacyConverter;
use App\Services\Reports\Report;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Converts the old cash book to double-entry (docs/GO-LIVE.md). Without --commit it does everything inside a database
 * transaction and undoes it, so the reports show exactly what a real run would do. Safe to run again.
 */
class ConvertFinance extends Command
{
    protected $signature = 'finance:convert
        {--answers= : The questions file with your answers filled in}
        {--commit : Save the result. Without this it is only a trial}
        {--dry-run : Only try (the default)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Convert the old finance records to double-entry. A trial run unless --commit is given';

    public function handle(LegacyConverter $converter): int
    {
        $commit = $this->option('commit') && ! $this->option('dry-run');
        $database = DB::connection()->getDatabaseName();
        $this->line("Database: {$database}. ".($commit ? 'The result will be saved.' : 'Trial run: nothing will be saved.'));
        $path = $this->option('answers');
        if ($path && ! is_readable($path)) {
            $this->error("Can't read {$path}.");

            return self::FAILURE;
        }
        if ($commit && ! $this->option('force') && ! $this->confirm("Have you made a backup, and do you want to convert \"{$database}\" now?")) {
            return self::FAILURE;
        }

        $log = new ConversionLog(($path ? ConversionLog::readAnswers($path) : []) + DB::table('conversion_answers')->pluck('answer', 'key')->all());
        DB::beginTransaction();
        try {
            $converter->convert($log);
            // Made only now, because the reports read the chart of accounts when they are created.
            $result = app(ConversionComparison::class)->report($log);
            $save = $commit && $log->questions === [] && $result->agrees;
            if ($save) {
                foreach ($log->used as $key => $answer) {
                    DB::table('conversion_answers')->updateOrInsert(['key' => $key], ['answer' => $answer, 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            if (! $e instanceof AccountingException) {
                throw $e;
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($log->done as $what => $count) {
            $this->line("  {$what}: {$count}");
        }
        $this->table(array_column($result->columns, 0), array_map(fn ($row) => array_map(fn ($key) => $result->text($row, $key), array_keys($result->columns)), $result->rows));
        array_map(fn ($note) => $this->line($note), $result->notes);
        $folder = $this->files(['questions' => $log->questionReport(), 'please-check' => $log->warningReport(), 'before-and-after' => $result]);
        $this->newLine();
        $this->line(count($log->questions).' questions, '.count($log->warnings)." things to check. Files: {$folder}");

        if ($log->questions !== []) {
            $this->warn(($commit ? 'Nothing was saved. ' : '').'Answer the questions in questions.csv, then run again with --answers=<file>. New questions can follow from an answer.');
        } elseif (! $result->agrees) {
            $this->error('Nothing was saved: the figures above do not agree.');
        } else {
            $this->info($save ? 'Converted and saved.' : 'Ready. Run again with --commit to save it.');
        }

        return $commit && ! $save ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<string, Report> $reports */
    private function files(array $reports): string
    {
        $folder = storage_path('app/private/conversion/'.now()->format('Ymd-His'));
        is_dir($folder) || mkdir($folder, 0770, true);
        foreach ($reports as $name => $report) {
            $file = fopen("{$folder}/{$name}.csv", 'w');
            $report->writeCsv($file);
            fclose($file);
        }

        return $folder;
    }
}
