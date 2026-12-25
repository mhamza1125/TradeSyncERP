<?php

namespace App\Services\Conversion;

use App\Services\Reports\Report;

/** The owner's answers, the questions still open, and everything worth knowing about the conversion. */
class ConversionLog
{
    public const SKIP = 'skip';

    /** @var array<string, array{record: string, question: string, options: string, hint: string}> */
    public array $questions = [];

    /** @var list<array{record: string, note: string}> */
    public array $warnings = [];

    /** @var array<string, string> why a record was not converted, by record key */
    public array $left = [];

    /** @var array<string, int> */
    public array $done = [];

    /** @var array<string, array{record: string, question: string, options: string, hint: string, answer: string}> kept in the questions file, so one file always holds every answer */
    private array $answered = [];

    /** @var array<string, string> answers that were used */
    public array $used = [];

    /** @param array<string, string> $answers by question key */
    public function __construct(private readonly array $answers = []) {}

    /**
     * The owner's answer to a question. Never guesses: without a valid answer the record is left out and the question is listed.
     *
     * @param  array<string, string|callable>  $options  example answer => pattern, or a function returning null for an invalid answer
     */
    public function ask(string $key, string $record, string $question, array $options, string $hint = ''): mixed
    {
        $answer = trim($this->answers[$key] ?? '');
        $row = ['record' => $record, 'question' => $question, 'options' => implode(' | ', [...array_keys($options), self::SKIP]), 'hint' => $hint];
        $this->answered[$key] = $row + ['answer' => $answer];
        if (strtolower($answer) === self::SKIP) {
            $this->used[$key] = self::SKIP;
            throw new Unresolved('left out, as you chose', skipped: true);
        }
        foreach ($answer === '' ? [] : $options as $test) {
            $result = is_string($test) ? (preg_match($test, $answer, $m) ? $m : null) : $test($answer);
            if ($result !== null) {
                $this->used[$key] = $answer;

                return $result;
            }
        }
        unset($this->answered[$key]);
        $this->questions[$key] = array_replace($row, ['question' => ($answer === '' ? '' : "\"{$answer}\" is not a possible answer. ").$question]);
        throw new Unresolved('waiting for an answer to '.$key);
    }

    public function warn(string $record, string $note): void
    {
        $this->warnings[] = compact('record', 'note');
    }

    public function count(string $what): void
    {
        $this->done[$what] = ($this->done[$what] ?? 0) + 1;
    }

    public function questionReport(): Report
    {
        $report = new Report('Questions', 'Fill in the last column, save as CSV and run the command again with --answers', [
            'key' => ['Question', 'text'], 'record' => ['Record', 'text'], 'question' => ['What we need to know', 'text'], 'options' => ['Possible answers', 'text'], 'hint' => ['Hint', 'text'], 'answer' => ['Your answer', 'text'],
        ]);
        foreach ($this->questions + $this->answered as $key => $q) {
            $report->row(['key' => $key] + $q);
        }

        return $report;
    }

    public function warningReport(): Report
    {
        $report = new Report('Please check', 'Converted, but worth looking at', ['record' => ['Record', 'text'], 'note' => ['Note', 'text']]);
        foreach ($this->warnings as $w) {
            $report->row($w);
        }

        return $report;
    }

    /** Answers from a filled-in questions file: the first column is the key, the last the answer. */
    public static function readAnswers(string $path): array
    {
        $answers = [];
        $file = fopen($path, 'r');
        while (($row = fgetcsv($file)) !== false) {
            $key = trim((string) ($row[0] ?? ''), "\xEF\xBB\xBF' ");
            if (count($row) >= 6 && str_contains($key, ':') && trim((string) $row[5]) !== '') {
                $answers[$key] = trim((string) $row[5]);
            }
        }
        fclose($file);

        return $answers;
    }
}
