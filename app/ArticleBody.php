<?php

namespace App;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArticleBody
{
    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function normalize(array $data): array
    {
        if (($data['body_format'] ?? 'markdown') !== 'blocks') {
            return $data;
        }
        $blocks = [];
        foreach ($data['body_blocks'] as $index => $block) {
            $type = $block['type'];
            $clean = ['id' => $block['id'], 'type' => $type];
            if ($type === 'embed') {
                $embed = $this->embed($block['embed_code'] ?? '', 'body_blocks.'.$index.'.embed_code');
                $clean += ['embed_code' => '<iframe src="'.$this->escape($embed['src']).'"></iframe>',
                    'title' => trim($block['title'] ?? '') ?: $embed['title'], 'height' => $block['height'] ?? $embed['height']];
            } elseif ($type === 'image') {
                if (empty($block['asset_id']) || empty(trim($block['alt'] ?? ''))) {
                    throw ValidationException::withMessages(['body_blocks.'.$index.'.alt' => 'Upload an editorial image and provide alternative text.']);
                }
                $clean += ['asset_id' => $block['asset_id'], 'alt' => $block['alt'], 'caption' => $block['caption'] ?? ''];
            } else {
                $html = $this->richHtml($block['html'] ?? '');
                if (trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
                    continue;
                }
                $clean['html'] = $html;
            }
            $blocks[] = $clean;
        }
        if ($blocks === []) {
            throw ValidationException::withMessages(['body_blocks' => 'Add article text, an image or an iframe embed.']);
        }

        return [...$data, 'body' => null, 'body_blocks' => $blocks];
    }

    /** @return array{src:string, title:string, height:int} */
    public function embed(string $code, string $field = 'embed_code'): array
    {
        $document = $this->document($code);
        $iframes = $document->getElementsByTagName('iframe');
        if ($iframes->length !== 1) {
            throw ValidationException::withMessages([$field => 'Paste embed code containing one iframe. Script-only embeds are not supported.']);
        }
        $iframe = $iframes->item(0);
        $src = html_entity_decode(trim($iframe->getAttribute('src')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = parse_url($src);
        $host = strtolower($url['host'] ?? '');
        $ownHosts = [parse_url(config('customer.public_url'), PHP_URL_HOST), parse_url(config('customer.app_url'), PHP_URL_HOST)];
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass']) || isset($url['port'])
            || in_array($host, $ownHosts, true) || ! in_array($host, config('content.embed_hosts'), true)
            || filter_var($host, FILTER_VALIDATE_IP) || preg_match('/[\x00-\x20]/', $src)) {
            throw ValidationException::withMessages([$field => 'Use an HTTPS iframe from an approved embed provider. Local pages, scripts and unapproved hosts are not allowed.']);
        }
        if (in_array($host, ['www.youtube.com', 'www.youtube-nocookie.com'], true) && ! str_starts_with($url['path'] ?? '', '/embed/')) {
            throw ValidationException::withMessages([$field => 'Use the YouTube embed code, with an /embed/ URL.']);
        }
        $height = filter_var($iframe->getAttribute('height'), FILTER_VALIDATE_INT);

        return ['src' => $src, 'title' => trim($iframe->getAttribute('title')) ?: 'Embedded content', 'height' => $height ? max(200, min(2000, $height)) : 450];
    }

    /** @param array<string, mixed> $data */
    public function render(array $data, bool $preview = false): string
    {
        if (($data['body_format'] ?? 'markdown') !== 'blocks') {
            return Str::markdown($data['body'] ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
        }
        $html = '';
        foreach ($data['body_blocks'] ?? [] as $block) {
            $type = $block['type'];
            if ($type === 'embed') {
                $embed = $this->embed($block['embed_code']);
                $title = $this->escape($block['title'] ?: $embed['title']);
                $height = max(200, min(2000, (int) $block['height']));
                $html .= '<figure class="article-embed"><iframe src="'.$this->escape($embed['src']).'" title="'.$title.'" height="'.$height.'" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-forms allow-presentation" allow="fullscreen; picture-in-picture" allowfullscreen></iframe></figure>';
            } elseif ($type === 'image') {
                $url = app(PublicContent::class)->assetUrl($block['asset_id'], $preview);
                $html .= '<figure class="article-image"><img src="'.$this->escape($url).'" alt="'.$this->escape($block['alt']).'" loading="lazy">';
                if (! empty($block['caption'])) {
                    $html .= '<figcaption>'.$this->escape($block['caption']).'</figcaption>';
                }
                $html .= '</figure>';
            } else {
                $content = $this->richHtml($block['html'] ?? '');
                $tag = match ($type) {
                    'heading' => 'h2', 'subheading' => 'h3', 'quote' => 'blockquote', default => 'p'
                };
                if (in_array($type, ['bullets', 'numbered'], true)) {
                    $tag = $type === 'bullets' ? 'ul' : 'ol';
                    $items = array_filter(preg_split('~<br\s*/?>|\r?\n~', $content), fn (string $item): bool => trim($item) !== '');
                    $content = implode('', array_map(fn (string $item): string => '<li>'.$item.'</li>', $items));
                }
                $html .= '<'.$tag.'>'.$content.'</'.$tag.'>';
            }
        }

        return $html;
    }

    public function richHtml(string $html): string
    {
        $document = $this->document($html);
        $body = $document->getElementsByTagName('body')->item(0);

        return trim($this->children($body), " \n\r\t");
    }

    private function document(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function children(?DOMNode $node): string
    {
        $result = '';
        foreach ($node?->childNodes ?? [] as $child) {
            if ($child instanceof DOMText) {
                $result .= $this->escape($child->textContent);
            } elseif ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'img', 'template'], true)) {
                    continue;
                }
                $content = $this->children($child);
                $tag = match ($tag) {
                    'b' => 'strong', 'i' => 'em', default => $tag
                };
                if ($tag === 'a') {
                    $href = trim($child->getAttribute('href'));
                    $safe = preg_match('~^(?:https?://|mailto:|/(?!/)|\#)~i', $href) && ! preg_match('/[\x00-\x20]/', $href);
                    $result .= $safe ? '<a href="'.$this->escape($href).'" rel="noopener noreferrer">'.$content.'</a>' : $content;
                } elseif ($tag === 'br') {
                    $result .= '<br>';
                } elseif (in_array($tag, ['strong', 'em', 'u', 's', 'code'], true)) {
                    $result .= '<'.$tag.'>'.$content.'</'.$tag.'>';
                } else {
                    $result .= $content.(in_array($tag, ['p', 'div', 'li'], true) ? '<br>' : '');
                }
            }
        }

        return $result;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
