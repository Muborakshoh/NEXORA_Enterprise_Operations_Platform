<?php

namespace App\Services\Analytics;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as Writer;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use RuntimeException;
use XMLWriter;

/** Turns a table into a file on the private disk. */
class TableWriter
{
    /** Format => extension. */
    public const EXTENSIONS = ['csv' => 'csv', 'excel' => 'xlsx', 'pdf' => 'pdf', 'json' => 'json', 'xml' => 'xml'];

    /** The most rows that a worker can turn into this format within its limits. */
    public const MAX_ROWS = ['csv' => 50000, 'json' => 50000, 'xml' => 50000, 'excel' => 10000, 'pdf' => 1000];

    /**
     * @param  list<string>  $columns
     * @param  list<list<mixed>>  $rows
     * @return array{file_path: string, file_size: int}
     */
    public function write(string $format, string $directory, string $title, array $columns, array $rows): array
    {
        $content = match ($format) {
            'csv' => $this->csv($columns, $rows),
            'json' => json_encode(
                array_map(fn (array $row) => array_combine($columns, $row), $rows),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
            ),
            'xml' => $this->xml($columns, $rows),
            'excel' => $this->excel($columns, $rows),
            'pdf' => $this->pdf($title, $columns, $rows),
        };

        $path = $directory.'/'.Str::uuid().'.'.self::EXTENSIONS[$format];
        if (! $this->disk()->put($path, $content)) {
            throw new RuntimeException('The file could not be stored.');
        }

        return ['file_path' => $path, 'file_size' => strlen($content)];
    }

    public function exists(?string $path): bool
    {
        return $path !== null && $this->disk()->exists($path);
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            $this->disk()->delete($path);
        }
    }

    public function download(string $path, string $name)
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $this->disk()->download($path, (Str::slug($name) ?: 'download').'.'.$extension);
    }

    private function disk()
    {
        return Storage::disk('local');
    }

    private function csv(array $columns, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $columns, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map($this->cell(...), $row), ',', '"', '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Text that a spreadsheet would run as a formula is marked as text; numbers stay numbers. */
    private function cell(mixed $value): string
    {
        $text = $this->text($value);

        return ! is_numeric($text) && preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    private function text(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }

    private function xml(array $columns, array $rows): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rows');
        foreach ($rows as $row) {
            $xml->startElement('row');
            foreach ($columns as $i => $column) {
                // Control characters are not allowed in XML, even escaped.
                $xml->writeElement($column, preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $this->text($row[$i])));
            }
            $xml->endElement();
        }
        $xml->endElement();

        return $xml->outputMemory();
    }

    private function excel(array $columns, array $rows): string
    {
        $sheet = new class($columns, $rows) extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithHeadings
        {
            public function __construct(private array $columns, private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return $this->columns;
            }

            /** Text stays text: never a formula. */
            public function bindValue(Cell $cell, $value): bool
            {
                if (is_string($value) && ! (is_numeric($value) && strlen($value) < 16)) {
                    $cell->setValueExplicit($value, DataType::TYPE_STRING);

                    return true;
                }

                return parent::bindValue($cell, $value);
            }
        };

        return Excel::raw($sheet, Writer::XLSX);
    }

    private function pdf(string $title, array $columns, array $rows): string
    {
        $line = fn (string $tag, array $cells) => '<tr>'.implode('', array_map(fn ($c) => "<$tag>".e($this->text($c))."</$tag>", $cells)).'</tr>';

        $html = '<meta charset="utf-8"><style>body{font-family:"DejaVu Sans";font-size:7px}h1{font-size:14px}'
            .'table{width:100%;border-collapse:collapse}td,th{border:1px solid #999;padding:3px;text-align:left;word-wrap:break-word}</style>'
            .'<h1>'.e($title).'</h1><p>'.now()->toDateTimeString().' UTC</p>'
            .'<table><thead>'.$line('th', $columns).'</thead><tbody>'
            .implode('', array_map(fn (array $row) => $line('td', $row), $rows)).'</tbody></table>';

        return Pdf::loadHTML($html)
            ->setPaper('a4', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false])
            ->output();
    }
}
