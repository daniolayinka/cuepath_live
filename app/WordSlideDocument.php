<?php

namespace App;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class WordSlideDocument
{
    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private ZipArchive $zip;

    private array $noteStyles = [];

    private array $styles = [];

    private array $relationships = [];

    private array $numbering = [];

    private array $images = [];

    private array $issues = [];

    private int $characters = 0;

    private array $limits;

    /**
     * @param  array{max_images: int, max_image_bytes: int}  $limits
     * @return array{blocks: array, images: array, issues: list<string>}
     */
    public function extract(string $source, string $imageDirectory, array $limits): array
    {
        $this->styles = $this->relationships = $this->numbering = $this->images = $this->issues = [];
        $this->characters = 0;
        $this->limits = $limits;
        $this->zip = new ZipArchive;
        $this->ensure($this->zip->open($source) === true, 'Choose a readable DOCX document.');
        try {
            $total = 0;
            $this->ensure($this->zip->numFiles <= 2000, 'The document contains too many package entries.');
            for ($i = 0; $i < $this->zip->numFiles; $i++) {
                $entry = $this->zip->statIndex($i);
                $total += $entry['size'];
                $this->ensure(! preg_match('~(^/|\\\\|(^|/)\.\.(/|$))~', $entry['name']) && $entry['size'] <= 10000000 && $total <= 100000000, 'This document exceeds the safe extraction limit.');
                if (preg_match('~^word/(embeddings|activeX)/|vbaProject~i', $entry['name'])) {
                    $this->issues[] = 'Embedded objects or macros';
                }
            }
            $styles = $this->xml('word/styles.xml', false);
            $this->noteStyles = WordNoteStyles::fromStyles($styles);
            if ($styles) {
                foreach ($styles->query('//w:style') as $style) {
                    $this->styles[$style->getAttributeNS(self::WORD, 'styleId')] = [
                        'name' => $styles->evaluate('string(w:name/@w:val)', $style),
                        'outline' => $styles->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $style),
                        'parent' => $styles->evaluate('string(w:basedOn/@w:val)', $style),
                        'number_id' => $styles->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $style),
                        'number_level' => $styles->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $style),
                    ];
                }
            }
            $rels = $this->xml('word/_rels/document.xml.rels', false);
            if ($rels) {
                foreach ($rels->query('/*/*') as $rel) {
                    $this->relationships[$rel->getAttribute('Id')] = ['target' => $rel->getAttribute('Target'), 'type' => $rel->getAttribute('Type'), 'external' => $rel->getAttribute('TargetMode') === 'External'];
                }
            }
            $this->readNumbering();
            $xpath = $this->xml('word/document.xml');
            foreach ($xpath->query('//w:p/w:sdt[w:sdtPr/w:tag[@w:val="CuePathStyleLabel"]]') as $label) {
                if (WordNoteStyles::markedNote($label->textContent) === null) {
                    $label->parentNode->removeChild($label);
                }
            }
            $blocks = [];
            foreach ($xpath->query('/w:document/w:body/*') as $node) {
                if ($node->localName === 'p') {
                    array_push($blocks, ...$this->paragraph($node, $xpath, $imageDirectory));
                } elseif ($node->localName !== 'sectPr') {
                    $this->issues[] = $node->localName === 'tbl' ? 'Tables' : 'Unsupported document block: '.$node->localName;
                }
            }
            foreach ($xpath->query('//w:drawing//a:graphicData') as $graphic) {
                if ($graphic->getAttribute('uri') !== 'http://schemas.openxmlformats.org/drawingml/2006/picture') {
                    $this->issues[] = 'Charts, diagrams or unsupported drawings';
                }
            }
            foreach (['//w:object' => 'Embedded objects', '//w:pict' => 'Legacy pictures', '//w:footnoteReference|//w:endnoteReference' => 'Footnotes or endnotes', '//w:ins|//w:del' => 'Tracked changes'] as $query => $label) {
                if ($xpath->query($query)->length) {
                    $this->issues[] = $label;
                }
            }
            $this->checkHeadersAndFooters($xpath);
            $this->ensure(count($blocks) > 0, 'The document contains no supported text or images.');

            return ['blocks' => $blocks, 'images' => $this->images, 'issues' => array_values(array_unique($this->issues))];
        } finally {
            $this->zip->close();
        }
    }

    private function paragraph(DOMElement $paragraph, DOMXPath $xpath, string $directory): array
    {
        $styleId = $xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $paragraph);
        $text = '';
        foreach ($xpath->query('.//w:t|.//w:br|.//w:tab', $paragraph) as $node) {
            $text .= match ($node->localName) {
                'br' => "\n", 'tab' => "\t", default => $node->textContent,
            };
        }
        $markedNote = WordNoteStyles::markedNote($text);
        if ($markedNote !== null || isset($this->noteStyles[$styleId])) {
            $this->ensure(! $xpath->query('.//w:drawing|.//w:pict|.//w:object', $paragraph)->length, 'Use text only in Presenter Notes.');
            $this->ensure($markedNote !== '', 'Write your private cue in the same paragraph after Presenter Notes:.');
            $text = $markedNote ?? $text;
            $this->characters += mb_strlen($text);
            $this->ensure($this->characters <= 200000, 'Documents may contain up to 200,000 characters.');

            return [['type' => 'presenter_note', 'text' => $text]];
        }
        $style = $this->style($styleId);
        $outline = $xpath->evaluate('string(w:pPr/w:outlineLvl/@w:val)', $paragraph);
        $outline = $outline !== '' ? $outline : $style['outline'];
        $heading = $outline !== '' && (int) $outline < 6 ? (int) $outline + 1 : null;
        if (preg_match('/^heading\s*([1-6])$/i', $style['name'] ?: $styleId, $match)) {
            $heading = (int) $match[1];
        }
        $role = in_array(strtolower($style['name'] ?: $styleId), ['title', 'subtitle', 'caption'], true) ? strtolower($style['name'] ?: $styleId) : null;
        $numberId = $xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $paragraph);
        $level = $xpath->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $paragraph);
        $numberId = $numberId !== '' ? $numberId : $style['number_id'];
        $levelValue = $level !== '' ? $level : $style['number_level'];
        $level = (int) $levelValue;
        if ($levelValue === '' && $styleId !== '') {
            $paragraphStyle = $styleId;
            $visitedStyles = [];
            while ($paragraphStyle !== '' && ! in_array($paragraphStyle, $visitedStyles, true) && count($visitedStyles) < 10) {
                foreach ($this->numbering[$numberId] ?? [] as $candidateLevel => $definition) {
                    if (($definition['style_id'] ?? null) === $paragraphStyle) {
                        $level = $candidateLevel;
                        break 2;
                    }
                }
                $visitedStyles[] = $paragraphStyle;
                $paragraphStyle = $this->styles[$paragraphStyle]['parent'] ?? '';
            }
        }
        if ($numberId !== '' && $numberId !== '0' && ! isset($this->numbering[$numberId][$level])) {
            $this->issues[] = 'Unresolved list numbering';
        }
        $list = $numberId !== '' && $numberId !== '0' ? ['id' => $numberId, 'level' => $level, ...($this->numbering[$numberId][$level] ?? ['format' => 'bullet', 'start' => 1, 'pattern' => '•'])] : null;
        if ($list !== null) {
            unset($list['style_id']);
        }
        $base = ['type' => 'text', 'heading' => $heading, 'role' => $role, 'list' => $list, 'runs' => []];
        $blocks = [];
        if ($xpath->query('w:pPr/w:pageBreakBefore[not(@w:val="0") and not(@w:val="false")]', $paragraph)->length) {
            $blocks[] = ['type' => 'break'];
        }
        $current = $base;
        foreach ($xpath->query('.//w:r', $paragraph) as $run) {
            $bold = $xpath->query('w:rPr/w:b[not(@w:val="0") and not(@w:val="false")]', $run)->length > 0;
            $italic = $xpath->query('w:rPr/w:i[not(@w:val="0") and not(@w:val="false")]', $run)->length > 0;
            foreach ($run->childNodes as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }
                if ($child->localName === 'drawing') {
                    $this->flush($blocks, $current);
                    foreach ($xpath->query('.//a:blip', $child) as $picture) {
                        $id = $picture->getAttributeNS(self::REL, 'embed');
                        if (! $id || $picture->hasAttributeNS(self::REL, 'link')) {
                            $this->issues[] = 'Linked external images';

                            continue;
                        }
                        $ref = $this->image($id, $directory);
                        if ($ref) {
                            $blocks[] = ['type' => 'image', 'ref' => $ref, 'caption' => [], 'floating' => $xpath->query('.//wp:anchor', $child)->length > 0];
                        }
                    }
                    $current = [...$base, 'heading' => null, 'list' => null, 'role' => null];
                } elseif ($child->localName === 'br' && $child->getAttributeNS(self::WORD, 'type') === 'page') {
                    $this->flush($blocks, $current);
                    $blocks[] = ['type' => 'break'];
                    $current = [...$base, 'heading' => null, 'list' => null, 'role' => null];
                } elseif (in_array($child->localName, ['t', 'br', 'tab'], true)) {
                    $text = match ($child->localName) {
                        'br' => "\n", 'tab' => "\t", default => $child->textContent
                    };
                    $this->characters += mb_strlen($text);
                    $this->ensure($this->characters <= 200000, 'Documents may contain up to 200,000 characters.');
                    $current['runs'][] = ['text' => $text, 'bold' => $bold, 'italic' => $italic];
                }
            }
        }
        $this->flush($blocks, $current);

        return $blocks;
    }

    private function flush(array &$blocks, array &$block): void
    {
        if (trim(implode('', array_column($block['runs'], 'text'))) !== '') {
            $blocks[] = $block;
        }
        $block['runs'] = [];
    }

    private function style(string $id, array $visited = []): array
    {
        $style = $this->styles[$id] ?? ['name' => '', 'outline' => '', 'parent' => '', 'number_id' => '', 'number_level' => ''];
        if ($style['parent'] && ! in_array($id, $visited, true) && count($visited) < 10) {
            $parent = $this->style($style['parent'], [...$visited, $id]);
            foreach (['outline', 'number_id', 'number_level'] as $key) {
                if ($style[$key] === '') {
                    $style[$key] = $parent[$key];
                }
            }
        }

        return $style;
    }

    private function image(string $id, string $directory): ?string
    {
        $rel = $this->relationships[$id] ?? null;
        if (! $rel || $rel['external'] || ! str_ends_with($rel['type'], '/image') || ! preg_match('~^(?:\./)?media/[a-zA-Z0-9_.-]+$~', $rel['target'])) {
            $this->issues[] = 'Unsupported or external image relationship';

            return null;
        }
        $entry = 'word/'.preg_replace('~^\./~', '', $rel['target']);
        $info = $this->zip->statName($entry);
        $this->ensure($info && $info['size'] <= $this->limits['max_image_bytes'], 'An embedded image exceeds the configured size limit.');
        File::ensureDirectoryExists($directory, 0700);
        $bytes = $this->zip->getFromName($entry);
        $this->ensure(is_string($bytes), 'An embedded image could not be read.');
        $ref = hash('sha256', $bytes);
        if (isset($this->images[$ref])) {
            return $ref;
        }
        $this->ensure(count($this->images) < $this->limits['max_images'], 'The document exceeds the configured image count limit.');
        $path = $directory.'/'.$ref;
        File::put($path, $bytes);
        unset($bytes);
        $dimensions = @getimagesize($path);
        if (! $dimensions || ! in_array($dimensions['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
            $this->issues[] = 'Images must be PNG, JPEG or WebP';
            File::delete($path);

            return null;
        }
        $this->ensure($dimensions[0] <= 8192 && $dimensions[1] <= 8192 && $dimensions[0] * $dimensions[1] <= 32000000, 'An embedded image exceeds the supported dimensions.');
        $this->images[$ref] = ['path' => $path, 'mime' => $dimensions['mime'], 'width' => $dimensions[0], 'height' => $dimensions[1], 'size' => filesize($path)];

        return $ref;
    }

    private function readNumbering(): void
    {
        $xpath = $this->xml('word/numbering.xml', false);
        if (! $xpath) {
            return;
        }
        $abstract = [];
        foreach ($xpath->query('//w:abstractNum') as $num) {
            $id = $num->getAttributeNS(self::WORD, 'abstractNumId');
            $abstract[$id] = ['levels' => [], 'style_link' => $xpath->evaluate('string(w:numStyleLink/@w:val)', $num)];
            foreach ($xpath->query('w:lvl', $num) as $level) {
                $abstract[$id]['levels'][(int) $level->getAttributeNS(self::WORD, 'ilvl')] = $this->readNumberingLevel($level, $xpath);
            }
        }
        $instances = [];
        foreach ($xpath->query('//w:num') as $num) {
            $instances[$num->getAttributeNS(self::WORD, 'numId')] = $num;
        }
        $resolve = function (string $id, array $visited = []) use (&$resolve, $abstract, $instances, $xpath): array {
            if (isset($this->numbering[$id])) {
                return $this->numbering[$id];
            }
            if (! isset($instances[$id]) || in_array($id, $visited, true) || count($visited) >= 10) {
                return [];
            }
            $num = $instances[$id];
            $definition = $abstract[$xpath->evaluate('string(w:abstractNumId/@w:val)', $num)] ?? ['levels' => [], 'style_link' => ''];
            $levels = $definition['levels'];
            if ($definition['style_link'] !== '') {
                $style = $this->style($definition['style_link']);
                $levels = array_replace($resolve($style['number_id'], [...$visited, $id]), $levels);
            }
            foreach ($xpath->query('w:lvlOverride', $num) as $override) {
                $level = (int) $override->getAttributeNS(self::WORD, 'ilvl');
                $replacement = $xpath->query('w:lvl', $override)->item(0);
                if ($replacement instanceof DOMElement) {
                    $levels[$level] = $this->readNumberingLevel($replacement, $xpath, $levels[$level] ?? []);
                }
                $start = $xpath->evaluate('string(w:startOverride/@w:val)', $override);
                if ($start !== '' && isset($levels[$level])) {
                    $levels[$level]['start'] = (int) $start;
                }
            }

            return $this->numbering[$id] = $levels;
        };
        foreach (array_keys($instances) as $id) {
            $resolve((string) $id);
        }
    }

    private function readNumberingLevel(DOMElement $level, DOMXPath $xpath, array $base = []): array
    {
        $values = ['format' => 'numFmt', 'pattern' => 'lvlText', 'style_id' => 'pStyle'];
        foreach ($values as $key => $element) {
            $node = $xpath->query('w:'.$element, $level)->item(0);
            if ($node instanceof DOMElement) {
                $base[$key] = $node->getAttributeNS(self::WORD, 'val');
            }
        }
        $start = $xpath->evaluate('string(w:start/@w:val)', $level);

        return ['format' => $base['format'] ?? 'bullet', 'start' => $start !== '' ? (int) $start : ($base['start'] ?? 1), 'pattern' => $base['pattern'] ?? '•', ...(isset($base['style_id']) ? ['style_id' => $base['style_id']] : [])];
    }

    private function checkHeadersAndFooters(DOMXPath $document): void
    {
        $checked = [];
        foreach ($document->query('//w:headerReference|//w:footerReference') as $reference) {
            $relationship = $this->relationships[$reference->getAttributeNS(self::REL, 'id')] ?? null;
            if (! $relationship || $relationship['external'] || ! preg_match('~^(?:\./)?[a-zA-Z0-9_.-]+\.xml$~', $relationship['target'])) {
                $this->issues[] = 'Unresolved header or footer';

                continue;
            }
            $entry = 'word/'.preg_replace('~^\./~', '', $relationship['target']);
            $root = $reference->localName === 'headerReference' ? 'hdr' : 'ftr';
            $key = $root.':'.$entry;
            if (isset($checked[$key])) {
                continue;
            }
            $checked[$key] = true;
            $part = $this->xml($entry, false);
            if (! $part || $part->query('/w:'.$root)->length !== 1) {
                $this->issues[] = 'Unresolved header or footer';

                continue;
            }
            if ($root === 'ftr') {
                $this->removeFooterPageNumbers($part);
            }
            if ($part->query('//w:t[normalize-space(.) != ""]|//w:instrText[normalize-space(.) != ""]|//w:drawing|//w:pict|//w:object|//w:tbl|//w:fldChar|//w:fldSimple|//w:sym')->length) {
                $this->issues[] = 'Headers or footers';
            }
        }
    }

    private function removeFooterPageNumbers(DOMXPath $footer): void
    {
        $isPageNumber = fn (string $instruction): bool => preg_match('~^PAGE(?:\s+[\\\\][*]\s+[a-z]+)*$~i', trim($instruction)) === 1;
        foreach ($footer->query('//w:fldSimple') as $field) {
            if ($isPageNumber($field->getAttributeNS(self::WORD, 'instr')) && ! $footer->query('.//w:drawing|.//w:pict|.//w:object|.//w:tbl|.//w:fldChar|.//w:fldSimple|.//w:sym', $field)->length) {
                $field->parentNode->removeChild($field);
            }
        }
        foreach ($footer->query('//w:p') as $paragraph) {
            $nodes = [];
            $instruction = '';
            $active = false;
            $valid = true;
            foreach ($footer->query('.//w:fldChar|.//w:instrText|.//w:t|.//w:drawing|.//w:pict|.//w:object|.//w:tbl|.//w:fldSimple|.//w:sym', $paragraph) as $node) {
                $fieldType = $node->localName === 'fldChar' ? $node->getAttributeNS(self::WORD, 'fldCharType') : '';
                if ($fieldType === 'begin' && ! $active) {
                    $active = true;
                    $nodes = [];
                    $instruction = '';
                    $valid = true;
                } elseif ($fieldType === 'begin') {
                    $valid = false;
                }
                if (! $active) {
                    continue;
                }
                $nodes[] = $node;
                if ($node->localName === 'instrText') {
                    $instruction .= $node->textContent;
                } elseif (! in_array($node->localName, ['fldChar', 't'], true)) {
                    $valid = false;
                }
                if ($fieldType === 'end') {
                    if ($valid && $isPageNumber($instruction)) {
                        foreach ($nodes as $fieldNode) {
                            $fieldNode->parentNode->removeChild($fieldNode);
                        }
                    }
                    $active = false;
                }
            }
        }
    }

    private function xml(string $entry, bool $required = true): ?DOMXPath
    {
        $xml = $this->zip->getFromName($entry);
        if ($xml === false && ! $required) {
            return null;
        }
        $this->ensure(is_string($xml) && ! preg_match('/<!DOCTYPE|<!ENTITY/i', $xml), 'This DOCX contains unsafe or unreadable XML.');
        $document = new DOMDocument;
        $this->ensure(@$document->loadXML($xml, LIBXML_NONET), 'This DOCX contains invalid XML.');
        $xpath = new DOMXPath($document);
        foreach (['w' => self::WORD, 'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main', 'wp' => 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing'] as $prefix => $namespace) {
            $xpath->registerNamespace($prefix, $namespace);
        }

        return $xpath;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['document' => $message]);
        }
    }
}
