<?php

namespace App\Libraries;

use RuntimeException;
use ZipArchive;

/**
 * Generator file Microsoft Excel (.xlsx / OOXML SpreadsheetML) ringan tanpa dependency eksternal.
 * Menghasilkan file .xlsx asli dengan header bergaya, auto-filter, freeze pane, wrap text,
 * dan lebar kolom otomatis sehingga langsung rapi di Excel region Indonesia maupun internasional.
 */
class SimpleXlsxWriter
{
    /**
     * Bangun konten biner file .xlsx.
     *
     * @param string              $sheetName Nama worksheet (maks 31 karakter)
     * @param string              $title     Judul laporan di baris 1
     * @param string              $subtitle  Subjudul / info waktu export di baris 2
     * @param array<int, array{label: string, width: float, align?: string, type?: string}> $columns
     * @param array<int, array<int, mixed>> $rows
     */
    public function build(
        string $sheetName,
        string $title,
        string $subtitle,
        array $columns,
        array $rows
    ): string {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif untuk membuat file Excel (.xlsx).');
        }

        $safeSheetName = $this->sanitizeSheetName($sheetName);
        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk export Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal membuka arsip ZIP untuk file Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($safeSheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->buildWorksheetXml($title, $subtitle, $columns, $rows));

        $zip->close();

        $binary = file_get_contents($tmpFile);
        @unlink($tmpFile);

        if ($binary === false) {
            throw new RuntimeException('Gagal membaca hasil file Excel (.xlsx).');
        }

        return $binary;
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbookXml(string $sheetName): string
    {
        $escaped = $this->xmlEscape($sheetName);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="' . $escaped . '" sheetId="1" r:id="rId1"/>'
            . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    /**
     * Style index:
     * 0 = Default
     * 1 = Judul Laporan (Bold 13pt Navy)
     * 2 = Subjudul (Italic 9.5pt Slate)
     * 3 = Header Tabel (Bold Putih, Fill Biru, Center, Border)
     * 4 = Data Kiri (Putih, Wrap, Top, Border)
     * 5 = Data Tengah (Putih, Wrap, Center, Top, Border)
     * 6 = Data Kiri Zebra (Abu-biru muda, Wrap, Top, Border)
     * 7 = Data Tengah Zebra (Abu-biru muda, Wrap, Center, Top, Border)
     */
    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="13"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="9.5"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="8">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /**
     * @param array<int, array{label: string, width: float, align?: string, type?: string}> $columns
     * @param array<int, array<int, mixed>> $rows
     */
    private function buildWorksheetXml(
        string $title,
        string $subtitle,
        array $columns,
        array $rows
    ): string {
        $colCount = max(1, count($columns));
        $lastColLetter = $this->colLetter($colCount);
        $headerRowNum = 4;
        $lastRowNum = $headerRowNum + count($rows);

        $colsXml = '<cols>';
        foreach ($columns as $idx => $col) {
            $cNum = $idx + 1;
            $width = number_format((float) ($col['width'] ?? 16), 2, '.', '');
            $colsXml .= '<col min="' . $cNum . '" max="' . $cNum . '" width="' . $width . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetData = '<sheetData>';

        // Baris 1: Judul
        $sheetData .= '<row r="1" ht="24" customHeight="1">'
            . $this->stringCell('A1', $title, 1)
            . '</row>';

        // Baris 2: Subjudul / Waktu Export
        $sheetData .= '<row r="2" ht="18" customHeight="1">'
            . $this->stringCell('A2', $subtitle, 2)
            . '</row>';

        // Baris 4: Header Tabel
        $sheetData .= '<row r="' . $headerRowNum . '" ht="28" customHeight="1">';
        foreach ($columns as $idx => $col) {
            $ref = $this->colLetter($idx + 1) . $headerRowNum;
            $sheetData .= $this->stringCell($ref, (string) ($col['label'] ?? ''), 3);
        }
        $sheetData .= '</row>';

        // Baris 5+: Data
        foreach ($rows as $rowIdx => $rowValues) {
            $excelRow = $headerRowNum + 1 + $rowIdx;
            $isZebra = ($rowIdx % 2) === 1;
            $sheetData .= '<row r="' . $excelRow . '">';

            foreach ($columns as $colIdx => $col) {
                $ref = $this->colLetter($colIdx + 1) . $excelRow;
                $val = $rowValues[$colIdx] ?? '';
                $isCenter = ($col['align'] ?? 'left') === 'center';
                $styleIdx = $isZebra ? ($isCenter ? 7 : 6) : ($isCenter ? 5 : 4);

                if (($col['type'] ?? 'string') === 'number' && is_numeric($val)) {
                    $sheetData .= '<c r="' . $ref . '" s="' . $styleIdx . '"><v>' . $val . '</v></c>';
                } else {
                    $sheetData .= $this->stringCell($ref, (string) $val, $styleIdx);
                }
            }

            $sheetData .= '</row>';
        }

        $sheetData .= '</sheetData>';

        $mergeXml = '<mergeCells count="2">'
            . '<mergeCell ref="A1:' . $lastColLetter . '1"/>'
            . '<mergeCell ref="A2:' . $lastColLetter . '2"/>'
            . '</mergeCells>';

        $autoFilterXml = '<autoFilter ref="A' . $headerRowNum . ':' . $lastColLetter . $lastRowNum . '"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $lastColLetter . $lastRowNum . '"/>'
            . '<sheetViews><sheetView tabSelected="1" workbookViewId="0">'
            . '<pane ySplit="' . $headerRowNum . '" topLeftCell="A' . ($headerRowNum + 1) . '" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . $colsXml
            . $sheetData
            . $autoFilterXml
            . $mergeXml
            . '<pageSetup orientation="landscape" paperSize="9"/>'
            . '</worksheet>';
    }

    private function stringCell(string $ref, string $value, int $styleIdx): string
    {
        $escaped = $this->xmlEscape($value);

        return '<c r="' . $ref . '" t="inlineStr" s="' . $styleIdx . '">'
            . '<is><t xml:space="preserve">' . $escaped . '</t></is>'
            . '</c>';
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = (int) (($index - $mod - 1) / 26);
        }

        return $letter;
    }

    private function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $name) ?? 'Laporan';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? 'Laporan');
        if ($clean === '') {
            $clean = 'Laporan';
        }

        return mb_substr($clean, 0, 31);
    }

    private function xmlEscape(string $value): string
    {
        // Normalisasi line ending dan hapus karakter kontrol yang tidak valid di XML 1.0
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
