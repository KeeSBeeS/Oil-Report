<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * An AI model asked for JSON in a fixed shape (a JSON schema). Used by
 * AnalysisService for both steps: reading the values from the lab report,
 * and writing the summary.
 */
interface JsonModel
{
    /**
     * @param string               $name        short name of the schema, e.g. "lab_extraction"
     * @param array<string, mixed> $schema      JSON schema; every object has additionalProperties false
     * @param string|null          $pdfPath     the lab report itself, for models that can read PDFs
     * @param float                $temperature used only by models that still accept it
     * @return array{data: ?array, raw: string, usage: array{prompt: int, output: int}, model: string}
     *         data is null when the answer could not be read as JSON
     */
    public function json(string $name, string $system, string $text, array $schema, ?string $pdfPath = null, float $temperature = 0.0): array;

    /** Whether the model reads the PDF file itself, so a scanned report without a text layer still works. */
    public function readsPdfs(): bool;

    /**
     * Check the key and model work, without analysing anything. Returns a
     * problem for the person, or null when it works.
     */
    public function check(): ?string;
}
