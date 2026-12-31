<?php

namespace App\Support;

use ZipArchive;

/** A small write-only .xlsx builder: text as inline strings, numbers as numbers, bold header rows. */
final class Xlsx
{
    /** @param array<int, array{name: string, rows: array<int, array>, bold?: int[], widths?: int[]}> $sheets */
    public static function write(string $path, array $sheets): void
    {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $types = $books = $rels = '';
        $used = [];
        foreach (array_values($sheets) as $i => $sheet) {
            $n = $i + 1;
            $name = mb_substr(preg_replace('~[\\\\/?*\[\]:]~u', ' ', $sheet['name']), 0, 28);
            $name = isset($used[$name]) ? $name.' '.$n : $name;
            $used[$name] = true;
            $types .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $books .= '<sheet name="'.self::esc($name)."\" sheetId=\"$n\" r:id=\"rId$n\"/>";
            $rels .= "<Relationship Id=\"rId$n\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";

            $cols = '';
            foreach ($sheet['widths'] ?? [] as $c => $w) {
                $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>';
            }
            $bold = array_flip($sheet['bold'] ?? []);
            $data = '';
            foreach (array_values($sheet['rows']) as $r => $row) {
                $data .= '<row r="'.($r + 1).'">';
                foreach (array_values($row) as $c => $value) {
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $ref = self::column($c).($r + 1);
                    $style = isset($bold[$r]) ? ' s="1"' : '';
                    // only real numbers become numeric cells; strings are never evaluated as formulas
                    $data .= is_int($value) || is_float($value)
                        ? "<c r=\"$ref\"$style><v>$value</v></c>"
                        : "<c r=\"$ref\"$style t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::esc((string) $value).'</t></is></c>';
                }
                $data .= '</row>';
            }
            $zip->addFromString("xl/worksheets/sheet$n.xml", $head.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .($cols ? "<cols>$cols</cols>" : '')."<sheetData>$data</sheetData></worksheet>");
        }
        $style = count($sheets) + 1;
        $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
        $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$books.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels
            ."<Relationship Id=\"rId$style\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $head.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->close();
    }

    private static function column(int $i): string
    {
        return ($i >= 26 ? chr(64 + intdiv($i, 26)) : '').chr(65 + $i % 26);
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
