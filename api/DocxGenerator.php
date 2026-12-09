<?php
/**
 * Generator Dokumen Microsoft Word (.docx) Resmi
 * Proyek: Air Cargo & Intermodal Terminal Management System
 * Dosen Pengampu: Dr. Tigor Franky, MT
 * Lembaga: Institut Transportasi dan Logistik (ITL) Trisakti & PT Aerospace Consultant Logistik
 */

if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/../config/database.php';
    jsonResponse([
        'success' => false,
        'message' => 'Akses langsung ke generator dokumen tidak diizinkan.'
    ], 403);
}

error_reporting(E_ALL);

class DocxGenerator {
    private $zip;
    private $filePath;
    private $bodyXml = '';

    public function __construct($filePath) {
        $this->filePath = $filePath;
        $this->zip = new ZipArchive();
        if ($this->zip->open($this->filePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception("Gagal membuat arsip DOCX di: " . $this->filePath);
        }
    }

    private function escape($text) {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public function addTitle($title, $subtitle = '', $meta = []) {
        $xml = '<w:p>';
        $xml .= '<w:pPr><w:jc w:val="center"/><w:spacing w:before="400" w:after="160"/></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="48"/><w:color w:val="0F4C81"/></w:rPr>';
        $xml .= '<w:t>' . $this->escape($title) . '</w:t></w:r>';
        $xml .= '</w:p>';

        if ($subtitle) {
            $xml .= '<w:p>';
            $xml .= '<w:pPr><w:jc w:val="center"/><w:spacing w:before="0" w:after="300"/></w:pPr>';
            $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:i/><w:sz w:val="26"/><w:color w:val="475569"/></w:rPr>';
            $xml .= '<w:t>' . $this->escape($subtitle) . '</w:t></w:r>';
            $xml .= '</w:p>';
        }

        if (!empty($meta)) {
            $xml .= '<w:tbl>';
            $xml .= '<w:tblPr><w:tblW w:w="9360" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders><w:top w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/><w:bottom w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/><w:left w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders></w:tblPr>';
            foreach ($meta as $k => $v) {
                $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
                $xml .= '<w:tc><w:tcPr><w:tcW w:w="3000" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F8FAFC"/><w:tcMar><w:top w:w="80" w:type="dxa"/><w:bottom w:w="80" w:type="dxa"/><w:left w:w="140" w:type="dxa"/><w:right w:w="140" w:type="dxa"/></w:tcMar></w:tcPr>';
                $xml .= '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="20"/><w:color w:val="1E3A8A"/></w:rPr><w:t>' . $this->escape($k) . '</w:t></w:r></w:p></w:tc>';
                $xml .= '<w:tc><w:tcPr><w:tcW w:w="6360" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F8FAFC"/><w:tcMar><w:top w:w="80" w:type="dxa"/><w:bottom w:w="80" w:type="dxa"/><w:left w:w="140" w:type="dxa"/><w:right w:w="140" w:type="dxa"/></w:tcMar></w:tcPr>';
                $xml .= '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="20"/><w:color w:val="334155"/></w:rPr><w:t>' . $this->escape($v) . '</w:t></w:r></w:p></w:tc>';
                $xml .= '</w:tr>';
            }
            $xml .= '</w:tbl>';
        }

        $xml .= '<w:p><w:pPr><w:spacing w:before="240" w:after="240"/></w:pPr></w:p>';
        $this->bodyXml .= $xml;
    }

    public function addHeading1($text) {
        $xml = '<w:p>';
        $xml .= '<w:pPr><w:spacing w:before="360" w:after="140"/><w:pBdr><w:bottom w:val="single" w:sz="14" w:space="4" w:color="0F4C81"/></w:pBdr></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="34"/><w:color w:val="0F4C81"/></w:rPr>';
        $xml .= '<w:t>' . $this->escape($text) . '</w:t></w:r>';
        $xml .= '</w:p>';
        $this->bodyXml .= $xml;
    }

    public function addHeading2($text) {
        $xml = '<w:p>';
        $xml .= '<w:pPr><w:spacing w:before="260" w:after="100"/></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="28"/><w:color w:val="1E3A8A"/></w:rPr>';
        $xml .= '<w:t>' . $this->escape($text) . '</w:t></w:r>';
        $xml .= '</w:p>';
        $this->bodyXml .= $xml;
    }

    public function addHeading3($text) {
        $xml = '<w:p>';
        $xml .= '<w:pPr><w:spacing w:before="180" w:after="80"/></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="24"/><w:color w:val="0284C7"/></w:rPr>';
        $xml .= '<w:t>' . $this->escape($text) . '</w:t></w:r>';
        $xml .= '</w:p>';
        $this->bodyXml .= $xml;
    }

    public function addParagraph($text, $boldPrefix = '', $italic = false, $color = '334155') {
        $xml = '<w:p>';
        $xml .= '<w:pPr><w:spacing w:before="60" w:after="100"/><w:jc w:val="both"/></w:pPr>';
        if ($boldPrefix) {
            $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="22"/><w:color w:val="0F172A"/></w:rPr>';
            $xml .= '<w:t xml:space="preserve">' . $this->escape($boldPrefix) . ' </w:t></w:r>';
        }
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/>';
        if ($italic) $xml .= '<w:i/>';
        $xml .= '<w:sz w:val="22"/><w:color w:val="' . $color . '"/></w:rPr>';
        $xml .= '<w:t xml:space="preserve">' . $this->escape($text) . '</w:t></w:r>';
        $xml .= '</w:p>';
        $this->bodyXml .= $xml;
    }

    public function addBullet($text, $boldPrefix = '') {
        $xml = '<w:p>';
        $xml .= '<w:pPr><w:spacing w:before="40" w:after="60"/><w:ind w:left="480" w:hanging="240"/><w:jc w:val="both"/></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:b/><w:sz w:val="20"/><w:color w:val="0F4C81"/></w:rPr><w:t xml:space="preserve">▪  </w:t></w:r>';
        if ($boldPrefix) {
            $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="22"/><w:color w:val="0F172A"/></w:rPr>';
            $xml .= '<w:t xml:space="preserve">' . $this->escape($boldPrefix) . ' </w:t></w:r>';
        }
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="22"/><w:color w:val="334155"/></w:rPr>';
        $xml .= '<w:t xml:space="preserve">' . $this->escape($text) . '</w:t></w:r>';
        $xml .= '</w:p>';
        $this->bodyXml .= $xml;
    }

    public function addCallout($title, $text, $type = 'info') {
        $borderColor = '0284C7';
        $bgColor = 'F0F9FF';
        $titleColor = '0369A1';

        if ($type === 'warning') {
            $borderColor = 'D97706';
            $bgColor = 'FFFBEB';
            $titleColor = 'B45309';
        } elseif ($type === 'danger') {
            $borderColor = 'DC2626';
            $bgColor = 'FEF2F2';
            $titleColor = 'B91C1C';
        } elseif ($type === 'success') {
            $borderColor = '16A34A';
            $bgColor = 'F0FDF4';
            $titleColor = '15803D';
        }

        $xml = '<w:tbl>';
        $xml .= '<w:tblPr><w:tblW w:w="9360" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders><w:top w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:left w:val="single" w:sz="36" w:space="0" w:color="' . $borderColor . '"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders></w:tblPr>';
        $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        $xml .= '<w:tc><w:tcPr><w:tcW w:w="9360" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="' . $bgColor . '"/><w:tcMar><w:top w:w="140" w:type="dxa"/><w:bottom w:w="140" w:type="dxa"/><w:left w:w="220" w:type="dxa"/><w:right w:w="180" w:type="dxa"/></w:tcMar></w:tcPr>';
        
        $xml .= '<w:p><w:pPr><w:spacing w:before="40" w:after="60"/></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="22"/><w:color w:val="' . $titleColor . '"/></w:rPr>';
        $xml .= '<w:t>' . $this->escape($title) . '</w:t></w:r></w:p>';

        $xml .= '<w:p><w:pPr><w:spacing w:before="0" w:after="40"/><w:jc w:val="both"/></w:pPr>';
        $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="21"/><w:color w:val="334155"/></w:rPr>';
        $xml .= '<w:t>' . $this->escape($text) . '</w:t></w:r></w:p>';

        $xml .= '</w:tc></w:tr></w:tbl>';
        $xml .= '<w:p><w:pPr><w:spacing w:before="100" w:after="100"/></w:pPr></w:p>';
        $this->bodyXml .= $xml;
    }

    public function addCodeBlock($title, $code) {
        $xml = '<w:tbl>';
        $xml .= '<w:tblPr><w:tblW w:w="9360" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders><w:top w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/><w:bottom w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/><w:right w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/><w:left w:val="single" w:sz="18" w:space="0" w:color="0F4C81"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders></w:tblPr>';
        $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        $xml .= '<w:tc><w:tcPr><w:tcW w:w="9360" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="F8FAFC"/><w:tcMar><w:top w:w="120" w:type="dxa"/><w:bottom w:w="120" w:type="dxa"/><w:left w:w="180" w:type="dxa"/><w:right w:w="180" w:type="dxa"/></w:tcMar></w:tcPr>';
        
        if ($title) {
            $xml .= '<w:p><w:pPr><w:spacing w:before="20" w:after="60"/></w:pPr>';
            $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="19"/><w:color w:val="0F4C81"/></w:rPr>';
            $xml .= '<w:t>' . $this->escape($title) . '</w:t></w:r></w:p>';
        }

        $lines = explode("\n", $code);
        foreach ($lines as $line) {
            $xml .= '<w:p><w:pPr><w:spacing w:before="0" w:after="0"/><w:jc w:val="left"/></w:pPr>';
            $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Consolas" w:hAnsi="Consolas"/><w:sz w:val="18"/><w:color w:val="1E293B"/></w:rPr>';
            $xml .= '<w:t xml:space="preserve">' . $this->escape($line) . '</w:t></w:r></w:p>';
        }

        $xml .= '</w:tc></w:tr></w:tbl>';
        $xml .= '<w:p><w:pPr><w:spacing w:before="100" w:after="100"/></w:pPr></w:p>';
        $this->bodyXml .= $xml;
    }

    public function addTable($headers, $rows, $colWidths = []) {
        $xml = '<w:tbl>';
        $xml .= '<w:tblPr><w:tblW w:w="9360" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders><w:top w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/><w:bottom w:val="single" w:sz="8" w:space="0" w:color="CBD5E1"/><w:left w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/><w:right w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/><w:insideH w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/></w:tblBorders></w:tblPr>';
        
        $numCols = count($headers);
        if (empty($colWidths)) {
            $defaultWidth = floor(9360 / $numCols);
            $colWidths = array_fill(0, $numCols, $defaultWidth);
        }

        // Header
        $xml .= '<w:tr><w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>';
        foreach ($headers as $i => $h) {
            $w = isset($colWidths[$i]) ? $colWidths[$i] : 2000;
            $xml .= '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="0F4C81"/><w:tcMar><w:top w:w="120" w:type="dxa"/><w:bottom w:w="120" w:type="dxa"/><w:left w:w="140" w:type="dxa"/><w:right w:w="140" w:type="dxa"/></w:tcMar></w:tcPr>';
            $xml .= '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/><w:jc w:val="center"/></w:pPr>';
            $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:b/><w:sz w:val="20"/><w:color w:val="FFFFFF"/></w:rPr>';
            $xml .= '<w:t>' . $this->escape($h) . '</w:t></w:r></w:p></w:tc>';
        }
        $xml .= '</w:tr>';

        // Rows
        foreach ($rows as $rIdx => $row) {
            $bgColor = ($rIdx % 2 === 1) ? 'F8FAFC' : 'FFFFFF';
            $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($row as $i => $cell) {
                $w = isset($colWidths[$i]) ? $colWidths[$i] : 2000;
                $xml .= '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="' . $bgColor . '"/><w:tcMar><w:top w:w="100" w:type="dxa"/><w:bottom w:w="100" w:type="dxa"/><w:left w:w="140" w:type="dxa"/><w:right w:w="140" w:type="dxa"/></w:tcMar></w:tcPr>';
                $xml .= '<w:p><w:pPr><w:spacing w:before="30" w:after="30"/><w:jc w:val="left"/></w:pPr>';
                $xml .= '<w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="20"/><w:color w:val="334155"/></w:rPr>';
                $xml .= '<w:t>' . $this->escape($cell) . '</w:t></w:r></w:p></w:tc>';
            }
            $xml .= '</w:tr>';
        }

        $xml .= '</w:tbl>';
        $xml .= '<w:p><w:pPr><w:spacing w:before="120" w:after="120"/></w:pPr></w:p>';
        $this->bodyXml .= $xml;
    }

    public function addPageBreak() {
        $this->bodyXml .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
    }

    public function save() {
        // [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
  <Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>
</Types>';
        $this->zip->addFromString('[Content_Types].xml', $contentTypes);

        // _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>';
        $this->zip->addFromString('_rels/.rels', $rootRels);

        // word/_rels/document.xml.rels
        $docRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';
        $this->zip->addFromString('word/_rels/document.xml.rels', $docRels);

        // word/styles.xml
        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:docDefaults>
    <w:rPrDefault>
      <w:rPr>
        <w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>
        <w:sz w:val="22"/>
        <w:color w:val="334155"/>
        <w:lang w:val="id-ID"/>
      </w:rPr>
    </w:rPrDefault>
    <w:pPrDefault>
      <w:pPr>
        <w:spacing w:before="60" w:after="100" w:line="260" w:lineRule="auto"/>
      </w:pPr>
    </w:pPrDefault>
  </w:docDefaults>
</w:styles>';
        $this->zip->addFromString('word/styles.xml', $styles);

        // word/document.xml
        $doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
            xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
            xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"
            xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
            xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
            xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
  <w:body>' . $this->bodyXml . '
    <w:sectPr>
      <w:pgSz w:w="12240" w:h="15840"/>
      <w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="720" w:footer="720" w:gutter="0"/>
    </w:sectPr>
  </w:body>
</w:document>';
        $this->zip->addFromString('word/document.xml', $doc);

        $this->zip->close();
    }
}
