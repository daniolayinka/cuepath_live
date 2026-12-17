<?php

namespace Tests\Feature;

use App\WordPresentation;
use App\WordSlideDocument;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class WordSlidesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/cuepath-word-test-'.Str::uuid();
        File::ensureDirectoryExists($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function package(string $body, array $files = []): string
    {
        $path = $this->directory.'/'.Str::uuid().'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"><w:body>'.$body.'</w:body></w:document>');
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return $path;
    }

    private function extract(string $path, array $limits = []): array
    {
        return app(WordSlideDocument::class)->extract($path, $this->directory.'/images', [...['max_images' => 50, 'max_image_bytes' => 5242880], ...$limits]);
    }

    public function test_extraction_preserves_style_structure_wording_emphasis_and_explicit_breaks(): void
    {
        $path = $this->package('<w:p><w:pPr><w:pStyle w:val="CustomHeading"/></w:pPr><w:r><w:t>Evidence &amp; decisions</w:t></w:r></w:p><w:p><w:r><w:rPr><w:b/><w:i/></w:rPr><w:t xml:space="preserve">Keep these words. </w:t><w:br/><w:t>Ẹ káàbọ̀. 欢迎</w:t></w:r><w:r><w:br w:type="page"/><w:t>Next page</w:t></w:r></w:p>', ['word/styles.xml' => '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:styleId="CustomHeading"><w:name w:val="A custom heading"/><w:pPr><w:outlineLvl w:val="1"/></w:pPr></w:style></w:styles>']);
        $result = $this->extract($path);
        $this->assertSame([], $result['issues']);
        $this->assertSame(2, $result['blocks'][0]['heading']);
        $this->assertSame('Evidence & decisions', $result['blocks'][0]['runs'][0]['text']);
        $this->assertSame("Keep these words. \nẸ káàbọ̀. 欢迎", implode('', array_column($result['blocks'][1]['runs'], 'text')));
        $this->assertTrue($result['blocks'][1]['runs'][0]['bold']);
        $this->assertTrue($result['blocks'][1]['runs'][0]['italic']);
        $this->assertSame('break', $result['blocks'][2]['type']);
        $this->assertSame('Next page', $result['blocks'][3]['runs'][0]['text']);
    }

    public function test_inline_images_keep_their_position_and_repeated_images_use_one_extracted_asset(): void
    {
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
        $picture = '<w:r><w:drawing><wp:inline><a:blip r:embed="rId1"/></wp:inline></w:drawing></w:r>';
        $path = $this->package('<w:p><w:r><w:t>Before image</w:t></w:r>'.$picture.'<w:r><w:t>After image</w:t></w:r></w:p><w:p>'.$picture.'</w:p>', ['word/_rels/document.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/photo.png"/></Relationships>', 'word/media/photo.png' => $image]);
        $result = $this->extract($path);
        $this->assertSame(['text', 'image', 'text', 'image'], array_column($result['blocks'], 'type'));
        $this->assertCount(1, $result['images']);
        $this->assertSame($result['blocks'][1]['ref'], $result['blocks'][3]['ref']);
        $this->assertSame($image, File::get(array_values($result['images'])[0]['path']));
    }

    public function test_numbering_keeps_its_identity_nesting_and_explicit_start(): void
    {
        $path = $this->package('<w:p><w:pPr><w:numPr><w:ilvl w:val="1"/><w:numId w:val="7"/></w:numPr></w:pPr><w:r><w:t>A nested item</w:t></w:r></w:p>', ['word/numbering.xml' => '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="1"><w:start w:val="3"/><w:numFmt w:val="lowerLetter"/><w:lvlText w:val="%2)"/></w:lvl></w:abstractNum><w:num w:numId="7"><w:abstractNumId w:val="0"/></w:num></w:numbering>']);
        $list = $this->extract($path)['blocks'][0]['list'];
        $this->assertSame(['id' => '7', 'level' => 1, 'format' => 'lowerLetter', 'start' => 3, 'pattern' => '%2)'], $list);
    }

    public function test_unsupported_content_is_reported_and_external_images_are_never_fetched(): void
    {
        $path = $this->package('<w:p><w:r><w:t>Keep text</w:t></w:r><w:r><w:drawing><a:blip r:link="external"/></w:drawing></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>A table</w:t></w:r></w:p></w:tc></w:tr></w:tbl>');
        $result = $this->extract($path);
        $this->assertContains('Linked external images', $result['issues']);
        $this->assertContains('Tables', $result['issues']);
        $this->assertSame([], $result['images']);
    }

    public function test_zip_path_traversal_is_rejected_before_any_image_is_written(): void
    {
        $this->expectException(ValidationException::class);
        $this->extract($this->package('<w:p><w:r><w:t>Safe text</w:t></w:r></w:p>', ['../outside' => 'bad']));
    }

    public function test_document_type_and_entity_declarations_are_rejected(): void
    {
        $path = $this->package('<w:p><w:r><w:t>Safe text</w:t></w:r></w:p>');
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('word/document.xml', '<!DOCTYPE document [<!ENTITY external SYSTEM "file:///etc/passwd">]><document>&external;</document>');
        $zip->close();
        $this->expectException(ValidationException::class);
        $this->extract($path);
    }

    public function test_compressed_archive_size_does_not_bypass_the_expanded_entry_limit(): void
    {
        $path = $this->package('<w:p><w:r><w:t>Small document</w:t></w:r></w:p>', ['word/large.xml' => str_repeat(' ', 10000001)]);
        $this->assertLessThan(200000, filesize($path));
        $this->expectException(ValidationException::class);
        $this->extract($path);
    }

    public function test_undefined_numbering_is_reported_instead_of_becoming_an_unnoticed_bullet(): void
    {
        $result = $this->extract($this->package('<w:p><w:pPr><w:numPr><w:numId w:val="9"/></w:numPr></w:pPr><w:r><w:t>Keep this item</w:t></w:r></w:p>'));
        $this->assertContains('Unresolved list numbering', $result['issues']);
        $this->assertSame('Keep this item', $result['blocks'][0]['runs'][0]['text']);
    }

    public function test_composition_keeps_text_after_an_image_in_a_following_continuation(): void
    {
        $runs = fn (string $text): array => ['type' => 'text', 'runs' => [['text' => $text]], 'heading' => null, 'role' => null, 'list' => null];
        $deck = app(WordPresentation::class)->compose([$runs('Before image'), ['type' => 'image', 'ref' => 'picture', 'caption' => []], $runs('After image')], [], 'Example');
        $this->assertCount(2, $deck['slides']);
        $this->assertSame(['text', 'image'], array_column($deck['slides'][0]['blocks'], 'type'));
        $this->assertSame('After image', $deck['slides'][1]['blocks'][0]['runs'][0]['text']);
    }

    public function test_a_full_list_level_override_is_resolved_even_when_abstract_levels_are_absent(): void
    {
        $body = '<w:p><w:pPr><w:numPr><w:ilvl w:val="1"/><w:numId w:val="7"/></w:numPr></w:pPr><w:r><w:t>Keep the numbered item</w:t></w:r></w:p>';
        $numbering = '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"/><w:num w:numId="7"><w:abstractNumId w:val="0"/><w:lvlOverride w:ilvl="1"><w:startOverride w:val="6"/><w:lvl w:ilvl="1"><w:start w:val="3"/><w:numFmt w:val="decimal"/><w:lvlText w:val="%2)"/></w:lvl></w:lvlOverride></w:num></w:numbering>';
        $result = $this->extract($this->package($body, ['word/numbering.xml' => $numbering]));
        $this->assertSame([], $result['issues']);
        $this->assertSame(['id' => '7', 'level' => 1, 'format' => 'decimal', 'start' => 6, 'pattern' => '%2)'], $result['blocks'][0]['list']);
    }

    public function test_numbering_style_links_resolve_forward_references_without_replacing_them_with_bullets(): void
    {
        $body = '<w:p><w:pPr><w:numPr><w:numId w:val="7"/></w:numPr></w:pPr><w:r><w:t>An alphabetical item</w:t></w:r></w:p>';
        $styles = '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:type="numbering" w:styleId="NumberingFormat"><w:pPr><w:numPr><w:numId w:val="99"/></w:numPr></w:pPr></w:style></w:styles>';
        $numbering = '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:numStyleLink w:val="NumberingFormat"/></w:abstractNum><w:abstractNum w:abstractNumId="1"><w:lvl w:ilvl="0"><w:start w:val="2"/><w:numFmt w:val="lowerLetter"/><w:lvlText w:val="%1."/></w:lvl></w:abstractNum><w:num w:numId="7"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="99"><w:abstractNumId w:val="1"/></w:num></w:numbering>';
        $result = $this->extract($this->package($body, ['word/styles.xml' => $styles, 'word/numbering.xml' => $numbering]));
        $this->assertSame([], $result['issues']);
        $this->assertSame('lowerLetter', $result['blocks'][0]['list']['format']);
        $this->assertSame(2, $result['blocks'][0]['list']['start']);
    }

    public function test_list_level_can_come_from_the_inherited_paragraph_style(): void
    {
        $body = '<w:p><w:pPr><w:pStyle w:val="CustomList"/></w:pPr><w:r><w:t>Nested by style</w:t></w:r></w:p>';
        $styles = '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:styleId="CustomList"><w:basedOn w:val="LinkedList"/></w:style><w:style w:styleId="LinkedList"><w:pPr><w:numPr><w:numId w:val="7"/></w:numPr></w:pPr></w:style></w:styles>';
        $numbering = '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="2"><w:start w:val="1"/><w:numFmt w:val="decimal"/><w:lvlText w:val="%3."/><w:pStyle w:val="LinkedList"/></w:lvl></w:abstractNum><w:num w:numId="7"><w:abstractNumId w:val="0"/></w:num></w:numbering>';
        $result = $this->extract($this->package($body, ['word/styles.xml' => $styles, 'word/numbering.xml' => $numbering]));
        $this->assertSame([], $result['issues']);
        $this->assertSame(2, $result['blocks'][0]['list']['level']);
        $this->assertArrayNotHasKey('style_id', $result['blocks'][0]['list']);
    }

    public function test_cyclic_numbering_style_links_remain_an_explicit_issue(): void
    {
        $body = '<w:p><w:pPr><w:numPr><w:numId w:val="7"/></w:numPr></w:pPr><w:r><w:t>Preserved text</w:t></w:r></w:p>';
        $styles = '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:styleId="Cycle"><w:pPr><w:numPr><w:numId w:val="7"/></w:numPr></w:pPr></w:style></w:styles>';
        $numbering = '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:abstractNum w:abstractNumId="0"><w:numStyleLink w:val="Cycle"/></w:abstractNum><w:num w:numId="7"><w:abstractNumId w:val="0"/></w:num></w:numbering>';
        $result = $this->extract($this->package($body, ['word/styles.xml' => $styles, 'word/numbering.xml' => $numbering]));
        $this->assertContains('Unresolved list numbering', $result['issues']);
        $this->assertSame('Preserved text', $result['blocks'][0]['runs'][0]['text']);
    }

    public function test_blank_header_and_footer_parts_do_not_block_body_conversion(): void
    {
        $body = '<w:p><w:r><w:t>Keep the body</w:t></w:r></w:p><w:sectPr><w:headerReference r:id="header"/><w:footerReference r:id="footer"/></w:sectPr>';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="header" Target="header1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header"/><Relationship Id="footer" Target="footer1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer"/></Relationships>';
        $result = $this->extract($this->package($body, ['word/_rels/document.xml.rels' => $rels, 'word/header1.xml' => '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p/></w:hdr>', 'word/footer1.xml' => '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:r><w:t>   </w:t></w:r></w:p></w:ftr>']));
        $this->assertSame([], $result['issues']);
        $this->assertSame('Keep the body', $result['blocks'][0]['runs'][0]['text']);
    }

    public function test_real_header_text_and_page_fields_are_not_silently_ignored(): void
    {
        $body = '<w:p><w:r><w:t>Keep the body</w:t></w:r></w:p><w:sectPr><w:headerReference r:id="header"/></w:sectPr>';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="header" Target="header1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header"/></Relationships>';
        foreach (['<w:r><w:t>Company heading</w:t></w:r>', '<w:fldSimple w:instr="PAGE"/>'] as $content) {
            $result = $this->extract($this->package($body, ['word/_rels/document.xml.rels' => $rels, 'word/header1.xml' => '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p>'.$content.'</w:p></w:hdr>']));
            $this->assertContains('Headers or footers', $result['issues']);
        }
    }

    public function test_footer_page_numbers_are_skipped_but_other_footer_content_remains_an_issue(): void
    {
        $body = '<w:p><w:r><w:t>Keep the body</w:t></w:r></w:p><w:sectPr><w:footerReference r:id="footer"/></w:sectPr>';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="footer" Target="footer1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer"/></Relationships>';
        $complex = '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>12</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>';
        foreach (['<w:fldSimple w:instr="PAGE"><w:r><w:t>12</w:t></w:r></w:fldSimple>', '<w:fldSimple w:instr="PAGE \\* MERGEFORMAT"><w:r><w:t>12</w:t></w:r></w:fldSimple>', $complex] as $field) {
            foreach (['', '<w:r><w:t>Confidential</w:t></w:r>'] as $extra) {
                $result = $this->extract($this->package($body, ['word/_rels/document.xml.rels' => $rels, 'word/footer1.xml' => '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p>'.$field.$extra.'</w:p></w:ftr>']));
                $this->assertSame($extra === '' ? [] : ['Headers or footers'], $result['issues']);
                $this->assertSame('Keep the body', $result['blocks'][0]['runs'][0]['text']);
            }
        }
        foreach (['<w:fldSimple w:instr="DATE"/>', '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText>PAGE</w:instrText></w:r>'] as $field) {
            $result = $this->extract($this->package($body, ['word/_rels/document.xml.rels' => $rels, 'word/footer1.xml' => '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p>'.$field.'</w:p></w:ftr>']));
            $this->assertSame(['Headers or footers'], $result['issues']);
        }
    }

    public function test_numbered_headings_keep_labels_and_sequence_when_they_start_slides(): void
    {
        $blocks = [];
        foreach ([1, 2, 3] as $position) {
            $blocks[] = ['type' => 'text', 'heading' => 2, 'runs' => [['text' => 'Section '.$position]], 'list' => ['id' => '7', 'level' => 0, 'format' => 'decimal', 'start' => 1, 'pattern' => '%1.']];
        }
        $deck = app(WordPresentation::class)->compose($blocks, [], 'Example');
        $this->assertSame(['1. Section 1', '2. Section 2', '3. Section 3'], array_column($deck['slides'], 'title'));
    }

    public function test_named_headings_take_precedence_over_imported_outline_levels_and_body_level_is_not_a_heading(): void
    {
        $body = '<w:p><w:pPr><w:pStyle w:val="H2"/></w:pPr><w:r><w:t>New slide</w:t></w:r></w:p><w:p><w:pPr><w:pStyle w:val="Body"/></w:pPr><w:r><w:t>Body text</w:t></w:r></w:p>';
        $styles = '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:styleId="H2"><w:name w:val="Heading 2"/><w:pPr><w:outlineLvl w:val="0"/></w:pPr></w:style><w:style w:styleId="Body"><w:pPr><w:outlineLvl w:val="9"/></w:pPr></w:style></w:styles>';
        $result = $this->extract($this->package($body, ['word/styles.xml' => $styles]));
        $this->assertSame(2, $result['blocks'][0]['heading']);
        $this->assertNull($result['blocks'][1]['heading']);
    }

    public function test_locally_supplied_review_document_preserves_all_body_text_and_resolves_numbering(): void
    {
        $source = getenv('WORD_SLIDES_REVIEW_DOCX');
        if (! $source) {
            $this->markTestSkipped('Set WORD_SLIDES_REVIEW_DOCX to inspect a supplied document without storing it in the repository.');
        }
        $result = $this->extract($source);
        $this->assertNotContains('Unresolved list numbering', $result['issues']);
        $this->assertSame([], $result['issues']);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($source));
        $xml = new \DOMDocument;
        $xml->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET);
        $zip->close();
        $xpath = new \DOMXPath($xml);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $original = '';
        foreach ($xpath->query('/w:document/w:body//w:t') as $text) {
            $original .= $text->textContent;
        }
        $extracted = '';
        foreach ($result['blocks'] as $block) {
            if ($block['type'] === 'text') {
                $extracted .= implode('', array_column($block['runs'], 'text'));
            }
        }
        $this->assertSame(preg_replace('/\s+/u', '', $original), preg_replace('/\s+/u', '', $extracted));
        $this->assertCount(11, array_filter($result['blocks'], fn (array $block): bool => ! empty($block['list'])));
        $deck = app(WordPresentation::class)->compose($result['blocks'], [], 'Review document');
        $this->assertNotEmpty($deck['slides']);
        if ($reviewDeck = getenv('WORD_SLIDES_REVIEW_DECK')) {
            File::put($reviewDeck, json_encode($deck, JSON_THROW_ON_ERROR));
        }
    }
}
