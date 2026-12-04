<?php
/**
 * AF Gym XLSX writer (pure PHP, no Composer / ZipArchive dependency).
 * Writes Office Open XML .xlsx files using standard stored ZIP entries.
 * The sheets are streamed to temporary files, not to public_html/uploads.
 */

final class GymXlsxZip
{
    private $output;
    private array $entries = [];

    public function __construct(string $filePath)
    {
        $this->output = fopen($filePath, 'wb');
        if ($this->output === false) {
            throw new RuntimeException('Unable to create XLSX file.');
        }
    }

    private static function writeAll($stream, string $data): void
    {
        $total = strlen($data);
        $offset = 0;
        while ($offset < $total) {
            $written = fwrite($stream, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Unable to write XLSX data.');
            }
            $offset += $written;
        }
    }

    public function addText(string $name, string $content): void
    {
        $size = strlen($content);
        $crc = (int) hexdec(hash('crc32b', $content));
        $offset = ftell($this->output);
        $this->localHeader($name, $size, $crc);
        self::writeAll($this->output, $content);
        $this->entries[] = ['name' => $name, 'size' => $size, 'crc' => $crc, 'offset' => $offset];
    }

    public function addFile(string $name, string $path): void
    {
        $size = filesize($path);
        if ($size === false || $size > 0xffffffff) {
            throw new RuntimeException('Excel worksheet is too large.');
        }
        $crc = (int) hexdec(hash_file('crc32b', $path));
        $offset = ftell($this->output);
        $this->localHeader($name, $size, $crc);
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to read temporary worksheet.');
        }
        try {
            $copied = stream_copy_to_stream($stream, $this->output);
            if ($copied !== $size) {
                throw new RuntimeException('Incomplete Excel worksheet data.');
            }
        } finally {
            fclose($stream);
        }
        $this->entries[] = ['name' => $name, 'size' => $size, 'crc' => $crc, 'offset' => $offset];
    }

    private function localHeader(string $name, int $size, int $crc): void
    {
        if ($size > 0xffffffff || ftell($this->output) > 0xffffffff) {
            throw new RuntimeException('XLSX exceeds standard ZIP size limit.');
        }
        self::writeAll(
            $this->output,
            pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 33, $crc, $size, $size, strlen($name), 0) . $name
        );
    }

    public function finish(): void
    {
        $start = ftell($this->output);
        foreach ($this->entries as $entry) {
            $name = $entry['name'];
            self::writeAll(
                $this->output,
                pack('VvvvvvvVVVvvvvvVV',
                    0x02014b50, 20, 20, 0, 0, 0, 33,
                    $entry['crc'], $entry['size'], $entry['size'],
                    strlen($name), 0, 0, 0, 0, 0, $entry['offset']
                ) . $name
            );
        }
        $end = ftell($this->output);
        $count = count($this->entries);
        if ($count > 65535 || $end > 0xffffffff) {
            throw new RuntimeException('XLSX archive exceeds standard ZIP limits.');
        }
        self::writeAll(
            $this->output,
            pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $end - $start, $start, 0)
        );
        fflush($this->output);
        fclose($this->output);
        $this->output = null;
    }

    public function __destruct()
    {
        if (is_resource($this->output)) {
            fclose($this->output);
        }
    }
}

function gymXlsxEscape($value): string
{
    $value = (string) $value;
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';
    // Excel's per-cell text limit (UTF-16 code units) is 32767; leave extra margin.
    $value = function_exists('mb_substr') ? mb_substr($value, 0, 16000, 'UTF-8') : substr($value, 0, 16000);
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function gymXlsxCol(int $index): string
{
    $label = '';
    while ($index >= 0) {
        $label = chr(65 + ($index % 26)) . $label;
        $index = intdiv($index, 26) - 1;
    }
    return $label;
}

function gymXlsxCell(string $address, $value, string $type, bool $striped = false): string
{
    if ($value === null || $value === '') {
        return '';
    }
    if ($type === 'int' || $type === 'money') {
        if (!is_numeric($value)) {
            return '';
        }
        $number = $type === 'int' ? (string) (int) $value : (string) (float) $value;
        $style = $type === 'money' ? ($striped ? 6 : 5) : ($striped ? 4 : 0);
        return '<c r="' . $address . '" s="' . $style . '"><v>' . $number . '</v></c>';
    }
    // Always use inline strings, never formulas, to avoid Excel formula injection.
    $style = $striped ? 4 : 0;
    return '<c r="' . $address . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
        . gymXlsxEscape($value) . '</t></is></c>';
}

/**
 * $columns: [['key'=>'...', 'label'=>'...', 'type'=>'text|money|int', 'width'=>...], ...].
 * $rows: generator / array of associative rows; supports streaming MySQL results.
 */
function gymXlsxWriteSheet(string $path, string $title, string $note, array $columns, iterable $rows): int
{
    $file = fopen($path, 'wb');
    if ($file === false) {
        throw new RuntimeException('Could not create worksheet.');
    }
    $count = count($columns);
    $lastCol = gymXlsxCol($count - 1);
    $row = 5;
    try {
        fwrite($file, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>');
        fwrite($file, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">');
        fwrite($file, '<sheetViews><sheetView workbookViewId="0"><pane ySplit="5" topLeftCell="A6" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        fwrite($file, '<sheetFormatPr defaultRowHeight="17"/><cols>');
        foreach ($columns as $i => $column) {
            $width = max(10, min(40, (int) ($column['width'] ?? 20)));
            $position = $i + 1;
            fwrite($file, '<col min="' . $position . '" max="' . $position . '" width="' . $width . '" customWidth="1"/>');
        }
        fwrite($file, '</cols><sheetData>');
        fwrite($file, '<row r="1" ht="35" customHeight="1"><c r="A1" s="1" t="inlineStr"><is><t>' . gymXlsxEscape('AF GYM | ' . $title) . '</t></is></c></row>');
        fwrite($file, '<row r="2"><c r="A2" s="2" t="inlineStr"><is><t>' . gymXlsxEscape('Exported: ' . date('d M Y, H:i') . ' MYT') . '</t></is></c></row>');
        fwrite($file, '<row r="3" ht="30" customHeight="1"><c r="A3" s="2" t="inlineStr"><is><t>' . gymXlsxEscape($note) . '</t></is></c></row>');
        fwrite($file, '<row r="5" ht="26" customHeight="1">');
        foreach ($columns as $i => $column) {
            fwrite($file, '<c r="' . gymXlsxCol($i) . '5" s="3" t="inlineStr"><is><t>' . gymXlsxEscape($column['label']) . '</t></is></c>');
        }
        fwrite($file, '</row>');
        foreach ($rows as $data) {
            if ($row >= 1048576) {
                throw new RuntimeException('Excel maximum worksheet row count was exceeded.');
            }
            $row++;
            $striped = (($row % 2) === 1);
            fwrite($file, '<row r="' . $row . '">');
            foreach ($columns as $i => $column) {
                fwrite($file, gymXlsxCell(gymXlsxCol($i) . $row, $data[$column['key']] ?? null, $column['type'] ?? 'text', $striped));
            }
            fwrite($file, '</row>');
        }
        fwrite($file, '</sheetData>');
        fwrite($file, '<autoFilter ref="A5:' . $lastCol . $row . '"/>');
        fwrite($file, '<mergeCells count="3"><mergeCell ref="A1:' . $lastCol . '1"/><mergeCell ref="A2:' . $lastCol . '2"/><mergeCell ref="A3:' . $lastCol . '3"/></mergeCells>');
        fwrite($file, '<pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/></worksheet>');
    } finally {
        fclose($file);
    }
    return $row - 5;
}

function gymXlsxStyles(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;RM &quot;#,##0.00;[Red](&quot;RM &quot;#,##0.00)"/></numFmts>'
        . '<fonts count="4">'
        . '<font><sz val="11"/><name val="Calibri"/><color rgb="FF20212A"/></font>'
        . '<font><b/><sz val="18"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
        . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF6B7280"/></font>'
        . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font></fonts>'
        . '<fills count="4"><fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF5722A2"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3EEFA"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="7">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="0" xfId="0" applyFill="1" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFill="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="3" borderId="0" xfId="0" applyNumberFormat="1" applyFill="1"/>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function gymXlsxBuild(string $outputPath, array $sheets): void
{
    $zip = new GymXlsxZip($outputPath);
    $count = count($sheets);
    $manifest = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
    $bookSheets = '';
    $relationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $names = '';
    foreach ($sheets as $index => $sheet) {
        $id = $index + 1;
        $manifest .= '<Override PartName="/xl/worksheets/sheet' . $id . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $bookSheets .= '<sheet name="' . gymXlsxEscape($sheet['name']) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
        $relationships .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $id . '.xml"/>';
        $names .= '<vt:lpstr>' . gymXlsxEscape($sheet['name']) . '</vt:lpstr>';
    }
    $manifest .= '</Types>';
    $relationships .= '<Relationship Id="rId' . ($count + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';
    $zip->addText('[Content_Types].xml', $manifest);
    $zip->addText('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>');
    $zip->addText('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<bookViews><workbookView/></bookViews><sheets>' . $bookSheets . '</sheets></workbook>');
    $zip->addText('xl/_rels/workbook.xml.rels', $relationships);
    $zip->addText('xl/styles.xml', gymXlsxStyles());
    $zip->addText('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
        . ' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"'
        . ' xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:creator>AF Gym</dc:creator><cp:lastModifiedBy>AF Gym Admin</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
        . '</cp:coreProperties>');
    $zip->addText('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
        . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
        . '<Application>AF Gym</Application><HeadingPairs><vt:vector size="2" baseType="variant">'
        . '<vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant>'
        . '<vt:variant><vt:i4>' . $count . '</vt:i4></vt:variant>'
        . '</vt:vector></HeadingPairs><TitlesOfParts><vt:vector size="' . $count . '" baseType="lpstr">'
        . $names . '</vt:vector></TitlesOfParts></Properties>');
    foreach ($sheets as $index => $sheet) {
        $zip->addFile('xl/worksheets/sheet' . ($index + 1) . '.xml', $sheet['path']);
    }
    $zip->finish();
}
