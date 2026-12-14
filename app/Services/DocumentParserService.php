<?php

namespace App\Services;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;

class DocumentParserService
{
    /**
     * Extract clean, normalized plain text from a PDF or DOCX contract file.
     */
    public function extractText(string $absolutePath, string $fileType): string
    {
        if (!file_exists($absolutePath)) {
            throw new RuntimeException("Contract file not found at path: {$absolutePath}");
        }

        $type = strtolower($fileType);

        $rawText = match ($type) {
            'pdf' => $this->extractFromPdf($absolutePath),
            'docx' => $this->extractFromDocx($absolutePath),
            default => throw new RuntimeException("Unsupported file type: {$fileType}. Only PDF and DOCX are supported."),
        };

        return $this->normalizeText($rawText);
    }

    protected function extractFromPdf(string $path): string
    {
        $parser = new PdfParser();
        $pdf = $parser->parseFile($path);
        $text = $pdf->getText();

        if (trim($text) === '') {
            throw new RuntimeException('Unable to extract readable text from PDF. Please ensure the PDF is not a scanned image without OCR.');
        }

        return $text;
    }

    protected function extractFromDocx(string $path): string
    {
        $phpWord = IOFactory::load($path);
        $buffer = [];

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $chunk = $this->extractElementText($element);
                if ($chunk !== '') {
                    $buffer[] = $chunk;
                }
            }
        }

        $text = implode("\n", $buffer);

        if (trim($text) === '') {
            throw new RuntimeException('The uploaded DOCX document contains no readable text.');
        }

        return $text;
    }

    protected function extractElementText(object $element): string
    {
        if ($element instanceof Text) {
            return (string) $element->getText();
        }

        if ($element instanceof TextBreak) {
            return "\n";
        }

        if ($element instanceof TextRun) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                $parts[] = $this->extractElementText($child);
            }
            return implode('', $parts);
        }

        if ($element instanceof Table) {
            $rowsText = [];
            foreach ($element->getRows() as $row) {
                $cellsText = [];
                foreach ($row->getCells() as $cell) {
                    $cellParts = [];
                    foreach ($cell->getElements() as $cellElement) {
                        $cellParts[] = $this->extractElementText($cellElement);
                    }
                    $cellsText[] = trim(implode(' ', $cellParts));
                }
                $rowsText[] = implode(' | ', array_filter($cellsText));
            }
            return implode("\n", array_filter($rowsText));
        }

        if ($element instanceof AbstractContainer) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                $parts[] = $this->extractElementText($child);
            }
            return implode("\n", array_filter($parts));
        }

        if (method_exists($element, 'getText')) {
            $value = $element->getText();
            return is_string($value) ? $value : '';
        }

        return '';
    }

    protected function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        return trim($text);
    }
}
