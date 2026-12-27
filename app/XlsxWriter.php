<?php
declare(strict_types=1);

/**
 * 轻量 XLSX 生成器：不依赖 Composer / PhpSpreadsheet。
 * 用法：
 *   $x = new XlsxWriter();
 *   $x->setWidths([14, 12, 18, 14, 12]);
 *   $x->addRow(['日期', '类型', '分类', '账户', '金额'], 'header');
 *   $x->addRow(['2026-01-01', '支出', '餐饮 / 午饭', '微信', 28.5], 'money');
 *   $x->download('账单.xlsx');
 */
class XlsxWriter
{
    private array $rows = [];
    private array $widths = [];
    private string $sheetName = 'Sheet1';

    private const STYLE = [
        'body' => 0,
        'header' => 1,
        'money' => 2,
        'title' => 3,
        'section' => 4,
        'note' => 5,
        'bold' => 6,
    ];

    public function __construct(string $sheetName = 'Sheet1')
    {
        $this->sheetName = mb_substr($sheetName, 0, 31) ?: 'Sheet1';
    }

    public function setWidths(array $widths): void
    {
        $this->widths = $widths;
    }

    /** 添加一行；$kind 决定样式 */
    public function addRow(array $values, string $kind = 'body', ?float $height = null): void
    {
        $this->rows[] = ['cells' => array_values($values), 'kind' => $kind, 'height' => $height];
    }

    public function addBlank(): void
    {
        $this->rows[] = ['cells' => [], 'kind' => 'body', 'height' => null];
    }

    private static function col(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = (int)(($n - $m) / 26);
        }
        return $s;
    }

    private static function xml(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function sheetXml(): string
    {
        $cols = '';
        if ($this->widths) {
            $cols = '<cols>';
            foreach ($this->widths as $i => $w) {
                $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float)$w . '" customWidth="1"/>';
            }
            $cols .= '</cols>';
        }

        $body = '';
        foreach ($this->rows as $idx => $row) {
            $r = $idx + 1;
            $heightAttr = $row['height'] ? ' ht="' . $row['height'] . '" customHeight="1"' : '';
            $body .= '<row r="' . $r . '"' . $heightAttr . '>';
            foreach ($row['cells'] as $ci => $value) {
                $ref = self::col($ci + 1) . $r;
                $style = self::STYLE[$row['kind']] ?? 0;
                if (is_int($value) || is_float($value)) {
                    $body .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $value . '</v></c>';
                } elseif ($value === null || $value === '') {
                    $body .= '<c r="' . $ref . '" s="' . $style . '"/>';
                } else {
                    $body .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
                        . self::xml((string)$value) . '</t></is></c>';
                }
            }
            $body .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18"/>'
            . $cols
            . '<sheetData>' . $body . '</sheetData>'
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '</worksheet>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="等线"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="等线"/></font>'
            . '<font><b/><sz val="14"/><name val="等线"/></font>'
            . '<font><sz val="11"/><color rgb="FF777777"/><name val="等线"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF111111"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFDDDDDD"/></left><right style="thin"><color rgb="FFDDDDDD"/></right>'
            . '<top style="thin"><color rgb="FFDDDDDD"/></top><bottom style="thin"><color rgb="FFDDDDDD"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /** 生成 xlsx 二进制内容 */
    public function build(): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未安装 PHP zip 扩展，无法生成 Excel 文件。');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('无法创建临时文件');
        }

        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml($this->sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml());
        $zip->close();

        $data = (string)file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }

    public function save(string $path): void
    {
        if (file_put_contents($path, $this->build()) === false) {
            throw new RuntimeException('文件写入失败：' . $path);
        }
    }

    public function download(string $filename): void
    {
        $data = $this->build();
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: no-store');
        echo $data;
        exit;
    }
}
