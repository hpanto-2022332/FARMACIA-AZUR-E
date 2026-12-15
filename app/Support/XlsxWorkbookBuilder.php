<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Generador OOXML (.xlsx) nativo en PHP puro usando ZipArchive.
 * Permite múltiples hojas, estilos corporativos AZUR-E, fórmulas =SUM()
 * y logotipo PNG incrustado en encabezado sin requerir ext-gd.
 */
class XlsxWorkbookBuilder
{
    public const STYLE_NORMAL = 0;

    public const STYLE_TITLE = 1;

    public const STYLE_SUBTITLE = 2;

    public const STYLE_META = 3;

    public const STYLE_TABLE_HEADER = 4;

    public const STYLE_CURRENCY = 5;

    public const STYLE_TOTAL_TEXT = 6;

    public const STYLE_TOTAL_CURRENCY = 7;

    public const STYLE_ZEBRA_TEXT = 8;

    public const STYLE_ZEBRA_CURRENCY = 9;

    public const STYLE_DANGER_TEXT = 10;

    public const STYLE_DANGER_CURRENCY = 11;

    public const STYLE_SUCCESS_CURRENCY = 12;

    public const STYLE_SECTION_HEADER = 13;

    public const STYLE_HEADER_DIVIDER = 14;

    public const STYLE_BOLD = 15;

    public const STYLE_CENTER = 16;

    protected ?string $logoPath = null;

    /**
     * @var array<int, array{
     *     name: string,
     *     rows: array<int, array<int, array{type: string, value: mixed, formula?: string, style: int}>>,
     *     rowHeights: array<int, float>,
     *     colWidths: array<int, float>,
     *     merges: array<int, string>
     * }>
     */
    protected array $sheets = [];

    public function setLogoPath(?string $path): self
    {
        $this->logoPath = ($path && is_file($path)) ? $path : null;

        return $this;
    }

    public function addSheet(string $name): int
    {
        $clean = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '-', $name) ?: 'Hoja';
        $clean = mb_substr($clean, 0, 31);

        $this->sheets[] = [
            'name' => $clean,
            'rows' => [],
            'rowHeights' => [],
            'colWidths' => [],
            'merges' => [],
        ];

        return count($this->sheets) - 1;
    }

    public function setCellString(int $sheetIndex, int $row, int $col, mixed $value, int $style = self::STYLE_NORMAL): self
    {
        $this->sheets[$sheetIndex]['rows'][$row][$col] = [
            'type' => 's',
            'value' => (string) ($value ?? ''),
            'style' => $style,
        ];

        return $this;
    }

    public function setCellNumber(int $sheetIndex, int $row, int $col, int|float $value, int $style = self::STYLE_NORMAL): self
    {
        $this->sheets[$sheetIndex]['rows'][$row][$col] = [
            'type' => 'n',
            'value' => $value,
            'style' => $style,
        ];

        return $this;
    }

    public function setCellFormula(
        int $sheetIndex,
        int $row,
        int $col,
        string $formula,
        int|float $cachedResult,
        int $style = self::STYLE_TOTAL_CURRENCY
    ): self {
        $this->sheets[$sheetIndex]['rows'][$row][$col] = [
            'type' => 'f',
            'formula' => ltrim($formula, '='),
            'value' => $cachedResult,
            'style' => $style,
        ];

        return $this;
    }

    public function setRowHeight(int $sheetIndex, int $row, float $height): self
    {
        $this->sheets[$sheetIndex]['rowHeights'][$row] = $height;

        return $this;
    }

    public function setColumnWidth(int $sheetIndex, int $col, float $width): self
    {
        $this->sheets[$sheetIndex]['colWidths'][$col] = $width;

        return $this;
    }

    /**
     * @param  array<int, float>  $widths  Índice 1-based de columna => ancho en caracteres
     */
    public function setColumnWidths(int $sheetIndex, array $widths): self
    {
        foreach ($widths as $col => $width) {
            $this->sheets[$sheetIndex]['colWidths'][(int) $col] = (float) $width;
        }

        return $this;
    }

    public function mergeCells(int $sheetIndex, string $range): self
    {
        $this->sheets[$sheetIndex]['merges'][] = $range;

        return $this;
    }

    /**
     * Aplica el encabezado institucional AZUR-E S.A. con el logo en A1:B4.
     */
    public function applyBrandHeader(int $sheetIndex, string $reportTitle, string $subtitle, int $lastColIndex): self
    {
        $lastColLetter = self::colLetter($lastColIndex);

        $this->setRowHeight($sheetIndex, 1, 24);
        $this->setRowHeight($sheetIndex, 2, 19);
        $this->setRowHeight($sheetIndex, 3, 16);
        $this->setRowHeight($sheetIndex, 4, 10);

        $this->mergeCells($sheetIndex, 'A1:B3');
        $this->mergeCells($sheetIndex, "C1:{$lastColLetter}1");
        $this->mergeCells($sheetIndex, "C2:{$lastColLetter}2");
        $this->mergeCells($sheetIndex, "C3:{$lastColLetter}3");

        $this->setCellString($sheetIndex, 1, 3, 'FARMACIA AZUR-E S.A.', self::STYLE_TITLE);
        $this->setCellString($sheetIndex, 2, 3, $reportTitle, self::STYLE_SUBTITLE);
        $this->setCellString($sheetIndex, 3, 3, $subtitle, self::STYLE_META);

        for ($col = 1; $col <= $lastColIndex; $col++) {
            $this->setCellString($sheetIndex, 4, $col, '', self::STYLE_HEADER_DIVIDER);
        }

        return $this;
    }

    public static function colLetter(int $colIndex): string
    {
        $letter = '';
        while ($colIndex > 0) {
            $mod = ($colIndex - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $colIndex = intdiv($colIndex - 1, 26);
        }

        return $letter;
    }

    public function saveToTempFile(string $prefix = 'azure_report_'): string
    {
        if (empty($this->sheets)) {
            throw new RuntimeException('El libro Excel debe contener al menos una hoja.');
        }

        $tmpBase = tempnam(sys_get_temp_dir(), $prefix);
        if ($tmpBase === false) {
            throw new RuntimeException('No se pudo crear archivo temporal para exportar Excel.');
        }

        $xlsxPath = $tmpBase . '.xlsx';
        @unlink($tmpBase);

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo inicializar el paquete ZIP de Excel.');
        }

        $hasLogo = $this->logoPath !== null && is_file($this->logoPath);
        $sheetCount = count($this->sheets);

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml($sheetCount, $hasLogo));
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml($sheetCount));
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        if ($hasLogo) {
            $zip->addFile($this->logoPath, 'xl/media/logo.png');
            $zip->addFromString('xl/drawings/drawing1.xml', $this->buildDrawingXml());
            $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $this->buildDrawingRelsXml());
        }

        foreach ($this->sheets as $index => $sheet) {
            $num = $index + 1;
            $zip->addFromString("xl/worksheets/sheet{$num}.xml", $this->buildWorksheetXml($sheet, $hasLogo));

            if ($hasLogo) {
                $zip->addFromString("xl/worksheets/_rels/sheet{$num}.xml.rels", $this->buildWorksheetRelsXml());
            }
        }

        $zip->close();

        return $xlsxPath;
    }

    protected function escapeXml(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function buildContentTypesXml(int $sheetCount, bool $hasLogo): string
    {
        $overrides = [
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>',
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>',
        ];

        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides[] = "<Override PartName=\"/xl/worksheets/sheet{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        $pngDefault = '';
        if ($hasLogo) {
            $pngDefault = '<Default Extension="png" ContentType="image/png"/>';
            $overrides[] = '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $pngDefault
            . implode('', $overrides)
            . '</Types>';
    }

    protected function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    protected function buildWorkbookXml(): string
    {
        $sheetsXml = '';
        foreach ($this->sheets as $index => $sheet) {
            $num = $index + 1;
            $name = $this->escapeXml($sheet['name']);
            $sheetsXml .= "<sheet name=\"{$name}\" sheetId=\"{$num}\" r:id=\"rId{$num}\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<sheets>{$sheetsXml}</sheets>"
            . '</workbook>';
    }

    protected function buildWorkbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= "<Relationship Id=\"rId{$i}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$i}.xml\"/>";
        }

        $styleId = $sheetCount + 1;
        $rels .= "<Relationship Id=\"rId{$styleId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    protected function buildWorksheetRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';
    }

    protected function buildDrawingRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo.png"/>'
            . '</Relationships>';
    }

    protected function buildDrawingXml(): string
    {
        // Dimensiones EMU proporcionales a 420x110 px (~2.5" ancho x 0.656" alto) en celda A1
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
            . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<xdr:oneCellAnchor>'
            . '<xdr:from><xdr:col>0</xdr:col><xdr:colOff>57150</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>57150</xdr:rowOff></xdr:from>'
            . '<xdr:ext cx="2286000" cy="600075"/>'
            . '<xdr:pic>'
            . '<xdr:nvPicPr>'
            . '<xdr:cNvPr id="1" name="Logo Farmacia AZUR-E"/>'
            . '<xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr>'
            . '</xdr:nvPicPr>'
            . '<xdr:blipFill>'
            . '<a:blip r:embed="rId1"/>'
            . '<a:stretch><a:fillRect/></a:stretch>'
            . '</xdr:blipFill>'
            . '<xdr:spPr>'
            . '<a:xfrm><a:off x="0" y="0"/><a:ext cx="2286000" cy="600075"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '</xdr:spPr>'
            . '</xdr:pic>'
            . '<xdr:clientData/>'
            . '</xdr:oneCellAnchor>'
            . '</xdr:wsDr>';
    }

    protected function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="&quot;Q&quot;#,##0.00;-&quot;Q&quot;#,##0.00;&quot;Q&quot;0.00"/>'
            . '</numFmts>'
            . '<fonts count="9">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="16"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF386DC3"/><name val="Calibri"/></font>'
            . '<font><sz val="9"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFEF4444"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF10B981"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF386DC3"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="6">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF386DC3"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF4F7FB"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEBF2FC"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="4">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="medium"><color rgb="FF386DC3"/></bottom><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FF386DC3"/></top><bottom style="double"><color rgb="FF386DC3"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="17">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="5" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="5" borderId="3" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="1" fillId="5" borderId="3" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="7" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="8" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="2" xfId="0" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '<dxfs count="0"/>'
            . '<tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>'
            . '</styleSheet>';
    }

    /**
     * @param  array{
     *     name: string,
     *     rows: array<int, array<int, array{type: string, value: mixed, formula?: string, style: int}>>,
     *     rowHeights: array<int, float>,
     *     colWidths: array<int, float>,
     *     merges: array<int, string>
     * }  $sheet
     */
    protected function buildWorksheetXml(array $sheet, bool $hasLogo): string
    {
        $colsXml = '';
        if (! empty($sheet['colWidths'])) {
            $colWidths = $sheet['colWidths'];
            ksort($colWidths);
            $colsXml .= '<cols>';
            foreach ($colWidths as $col => $width) {
                $colsXml .= "<col min=\"{$col}\" max=\"{$col}\" width=\"{$width}\" customWidth=\"1\"/>";
            }
            $colsXml .= '</cols>';
        }

        $rows = $sheet['rows'];
        ksort($rows);
        $sheetDataXml = '<sheetData>';

        foreach ($rows as $rowIdx => $cols) {
            ksort($cols);
            $heightAttr = isset($sheet['rowHeights'][$rowIdx])
                ? " ht=\"{$sheet['rowHeights'][$rowIdx]}\" customHeight=\"1\""
                : '';

            $sheetDataXml .= "<row r=\"{$rowIdx}\"{$heightAttr}>";

            foreach ($cols as $colIdx => $cell) {
                $ref = self::colLetter($colIdx) . $rowIdx;
                $s = (int) $cell['style'];

                if ($cell['type'] === 'f') {
                    $formula = $this->escapeXml((string) ($cell['formula'] ?? ''));
                    $val = is_numeric($cell['value']) ? $cell['value'] : 0;
                    $sheetDataXml .= "<c r=\"{$ref}\" s=\"{$s}\"><f>{$formula}</f><v>{$val}</v></c>";
                } elseif ($cell['type'] === 'n') {
                    $val = is_numeric($cell['value']) ? $cell['value'] : 0;
                    $sheetDataXml .= "<c r=\"{$ref}\" s=\"{$s}\"><v>{$val}</v></c>";
                } else {
                    $escaped = $this->escapeXml((string) $cell['value']);
                    $sheetDataXml .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"{$s}\"><is><t>{$escaped}</t></is></c>";
                }
            }

            $sheetDataXml .= '</row>';
        }

        $sheetDataXml .= '</sheetData>';

        $mergesXml = '';
        if (! empty($sheet['merges'])) {
            $count = count($sheet['merges']);
            $mergesXml .= "<mergeCells count=\"{$count}\">";
            foreach ($sheet['merges'] as $range) {
                $mergesXml .= '<mergeCell ref="' . $this->escapeXml($range) . '"/>';
            }
            $mergesXml .= '</mergeCells>';
        }

        $drawingXml = $hasLogo ? '<drawing r:id="rId1"/>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . $colsXml
            . $sheetDataXml
            . $mergesXml
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . $drawingXml
            . '</worksheet>';
    }
}
