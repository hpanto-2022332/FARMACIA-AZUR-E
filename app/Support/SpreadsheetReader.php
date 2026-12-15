<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lector ligero en PHP puro para archivos Excel (.xlsx) y CSV/TXT (.csv)
 * sin requerir ext-gd ni paquetes externos.
 */
class SpreadsheetReader
{
    /**
     * Lee encabezados y filas de datos de un archivo .xlsx o .csv.
     * Detecta automáticamente la fila real de encabezados (saltando logos o títulos superiores).
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    public static function read(string $path, ?string $originalName = null): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('El archivo cargado no se encuentra disponible en el servidor.');
        }

        $ext = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));

        $rawRows = match ($ext) {
            'xlsx' => self::readXlsxRows($path),
            'csv', 'txt' => self::readCsvRows($path),
            default => throw new RuntimeException("Formato '.{$ext}' no soportado. Sube un archivo .xlsx o .csv."),
        };

        if (empty($rawRows)) {
            throw new RuntimeException('El archivo está vacío o no contiene filas legibles.');
        }

        $headerRowIndex = self::detectHeaderRowIndex($rawRows);
        $rawHeaders = $rawRows[$headerRowIndex] ?? [];

        // Recortamos columnas vacías al final y asignamos nombre seguro a encabezados vacíos intermedios.
        $maxCol = 0;
        foreach ($rawHeaders as $colIdx => $val) {
            if (trim((string) $val) !== '') {
                $maxCol = max($maxCol, $colIdx);
            }
        }

        $headers = [];
        for ($c = 0; $c <= $maxCol; $c++) {
            $label = trim((string) ($rawHeaders[$c] ?? ''));
            $headers[$c] = $label !== '' ? $label : ('Columna_' . ($c + 1));
        }

        $dataRows = [];
        $totalRaw = count($rawRows);

        for ($r = $headerRowIndex + 1; $r < $totalRaw; $r++) {
            $row = $rawRows[$r];
            $normalized = [];
            $hasContent = false;

            for ($c = 0; $c <= $maxCol; $c++) {
                $val = trim((string) ($row[$c] ?? ''));
                if ($val !== '') {
                    $hasContent = true;
                }
                $normalized[$c] = $val;
            }

            if ($hasContent) {
                $dataRows[] = $normalized;
            }
        }

        return [
            'headers' => $headers,
            'rows' => $dataRows,
        ];
    }

    /**
     * Convierte un número serial de fecha Excel (base 1899-12-30) o texto común a Y-m-d.
     */
    public static function parseDateValue(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return null;
        }

        if (is_numeric($val)) {
            $serial = (float) $val;
            if ($serial > 20000 && $serial < 80000) {
                $unix = (int) round(($serial - 25569) * 86400);

                return gmdate('Y-m-d', $unix);
            }
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'Y/m/d'] as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat($fmt, $val);
            if ($dt !== false) {
                return $dt->format('Y-m-d');
            }
        }

        $ts = strtotime($val);

        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    /**
     * @return array<int, array<int, string>>
     */
    protected static function readXlsxRows(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('No se pudo abrir el archivo Excel (.xlsx). Verifica que no esté corrupto o protegido con contraseña.');
        }

        try {
            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $ss = @simplexml_load_string($ssXml);
                if ($ss instanceof SimpleXMLElement) {
                    foreach ($ss->si as $si) {
                        $text = '';
                        if (isset($si->t)) {
                            $text = (string) $si->t;
                        } elseif (isset($si->r)) {
                            foreach ($si->r as $run) {
                                $text .= (string) ($run->t ?? '');
                            }
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }

            $sheetPath = self::resolveFirstSheetPath($zip);
            $sheetXmlStr = $zip->getFromName($sheetPath);
            if ($sheetXmlStr === false) {
                throw new RuntimeException('No se encontró la hoja principal dentro del archivo Excel.');
            }

            $sheetXml = @simplexml_load_string($sheetXmlStr);
            if (! $sheetXml instanceof SimpleXMLElement || ! isset($sheetXml->sheetData)) {
                throw new RuntimeException('Estructura de hoja Excel inválida.');
            }

            $rows = [];
            foreach ($sheetXml->sheetData->row as $rowNode) {
                $rowCells = [];
                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $colIdx = $ref !== '' ? self::colIndexFromRef($ref) : count($rowCells);
                    $type = (string) ($cell['t'] ?? '');
                    $value = '';

                    if ($type === 's') {
                        $idx = (int) ((string) ($cell->v ?? 0));
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $value = (string) $cell->is->t;
                        } elseif (isset($cell->is->r)) {
                            foreach ($cell->is->r as $run) {
                                $value .= (string) ($run->t ?? '');
                            }
                        }
                    } elseif ($type === 'b') {
                        $value = ((string) ($cell->v ?? '0')) === '1' ? 'SI' : 'NO';
                    } else {
                        $value = (string) ($cell->v ?? '');
                    }

                    $rowCells[$colIdx] = trim($value);
                }

                if (! empty($rowCells)) {
                    $rows[] = $rowCells;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    protected static function resolveFirstSheetPath(ZipArchive $zip): string
    {
        $wbXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($wbXml !== false && $relsXml !== false) {
            $wb = @simplexml_load_string($wbXml);
            $rels = @simplexml_load_string($relsXml);

            if ($wb instanceof SimpleXMLElement && $rels instanceof SimpleXMLElement) {
                $firstSheet = $wb->sheets->sheet[0] ?? null;
                if ($firstSheet) {
                    $rNs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rId = (string) ($rNs['id'] ?? '');
                    foreach ($rels->Relationship as $rel) {
                        if ((string) $rel['Id'] === $rId) {
                            $target = ltrim((string) $rel['Target'], '/');

                            return str_starts_with($target, 'xl/') ? $target : "xl/{$target}";
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    protected static function colIndexFromRef(string $ref): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $matches)) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * @return array<int, array<int, string>>
     */
    protected static function readCsvRows(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('No se pudo leer el archivo CSV.');
        }

        // Remueve BOM UTF-8 y convierte desde Windows-1252 si es necesario.
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252, ISO-8859-1');
        }

        $lines = preg_split("/\r\n|\n|\r/", $content) ?: [];
        $sample = implode("\n", array_slice($lines, 0, 5));
        $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parsed = str_getcsv($line, $delimiter);
            $rows[] = array_map(fn ($v) => trim((string) $v), $parsed);
        }

        return $rows;
    }

    /**
     * Encuentra la fila de encabezados reales (ignorando banners/logos corporativos superiores).
     *
     * @param  array<int, array<int, string>>  $rows
     */
    protected static function detectHeaderRowIndex(array $rows): int
    {
        $keywords = ['sku', 'codigo', 'nombre', 'medicamento', 'producto', 'precio', 'stock', 'cantidad', 'existencia', 'forma', 'uso', 'dosis', 'categoria', 'laboratorio', 'blister'];
        $scanLimit = min(15, count($rows));

        for ($i = 0; $i < $scanLimit; $i++) {
            $nonEmpty = array_filter($rows[$i], fn ($v) => trim((string) $v) !== '');
            if (count($nonEmpty) < 3) {
                continue;
            }

            $joined = mb_strtolower(implode(' ', $nonEmpty));
            foreach ($keywords as $kw) {
                if (str_contains($joined, $kw)) {
                    return $i;
                }
            }
        }

        return 0;
    }
}
