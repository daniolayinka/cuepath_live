<?php

namespace App;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class DocumentPages
{
    public function docx(string $path, int $fontSize = 52): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->invalid();
        }
        try {
            $total = 0;
            if ($zip->numFiles > 2000) {
                $this->invalid();
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $total += $stat['size'];
                if ($total > 100000000 || $stat['size'] > 10000000 || str_contains($stat['name'], '../')) {
                    $this->invalid();
                }
            }
            $xml = $zip->getFromName('word/document.xml');
            if (! is_string($xml) || str_contains(strtoupper($xml), '<!DOCTYPE') || str_contains(strtoupper($xml), '<!ENTITY')) {
                $this->invalid();
            }
            $doc = new DOMDocument;
            if (! @$doc->loadXML($xml, LIBXML_NONET)) {
                $this->invalid();
            }
            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $styleXml = $zip->getFromName('word/styles.xml');
            $styles = null;
            if ($styleXml !== false) {
                $styleDoc = new DOMDocument;
                if (preg_match('/<!DOCTYPE|<!ENTITY/i', $styleXml) || ! @$styleDoc->loadXML($styleXml, LIBXML_NONET)) {
                    $this->invalid();
                }
                $styles = new DOMXPath($styleDoc);
                $styles->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            }
            $noteStyles = WordNoteStyles::fromStyles($styles);
            foreach ($xpath->query('//w:p/w:sdt[w:sdtPr/w:tag[@w:val="CuePathStyleLabel"]]') as $label) {
                if (WordNoteStyles::markedNote($label->textContent) === null) {
                    $label->parentNode->removeChild($label);
                }
            }
            $paragraphs = [];
            foreach ($xpath->query('//w:body//w:p') as $paragraph) {
                $text = '';
                foreach ($xpath->query('.//w:t|.//w:br|.//w:tab', $paragraph) as $node) {
                    $text .= match ($node->localName) {
                        'br' => "\n", 'tab' => '    ', default => $node->textContent,
                    };
                }
                if (WordNoteStyles::markedNote($text) !== null || isset($noteStyles[$xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $paragraph)])) {
                    throw ValidationException::withMessages(['document' => 'This document has private presenter notes. Use Create slides from DOCX in Studio Files to preserve them.']);
                }
                $paragraphs[] = $text;
            }
            $text = trim(implode("\n\n", $paragraphs));
            if ($text === '' || mb_strlen($text) > 200000) {
                throw ValidationException::withMessages(['document' => 'Choose a DOCX with selectable text, up to 200,000 characters. Images and embedded objects are not included in text presentation pages.']);
            }

            return ['text' => $text, ...$this->paginate($text, $fontSize)];
        } finally {
            $zip->close();
        }
    }

    public function paginate(string $text, int $fontSize): array
    {
        $fontSize = max(32, min(88, $fontSize));
        $columns = (int) floor(1720 / ($fontSize * 0.65));
        $rows = (int) floor(880 / ($fontSize * 1.4));
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $paragraph) {
            $remaining = $paragraph;
            while (mb_strwidth($remaining) > $columns) {
                $line = mb_strimwidth($remaining, 0, $columns, '', 'UTF-8');
                $space = mb_strrpos($line, ' ');
                if ($space !== false && $space > $columns / 2) {
                    $line = mb_substr($line, 0, $space);
                }
                $lines[] = $line;
                $remaining = ltrim(mb_substr($remaining, mb_strlen($line)));
            }
            $lines[] = $remaining;
        }
        $pages = array_map(fn ($page) => implode("\n", $page), array_chunk($lines, max(1, $rows)));
        if (count($pages) > 500) {
            throw ValidationException::withMessages(['document' => 'This document exceeds the 500-page presentation limit. Split it into smaller documents.']);
        }

        return ['font_size' => $fontSize, 'page_texts' => $pages, 'pages' => count($pages), 'format' => 'landscape'];
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['document' => 'This DOCX could not be read safely. Export a new .docx file and try again.']);
    }
}
