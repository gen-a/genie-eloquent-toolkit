<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Concerns;

/**
 * Provides safe conversion of a small BBC-style markup language to plain text or HTML.
 *
 * Supported tags: [b], [i], [u], [ul], [li], [br], [url] and [url=...].
 * Unknown and malformed tags are retained as text and escaped in HTML output.
 */
trait HasBbcText
{
    /**
     * Removes supported BBC tags while preserving their textual content.
     * Line-break tags are converted to spaces.
     */
    private function clearBbc(string $source): string
    {
        $offset = 0;

        return $this->parseBbc($source, $offset, null, false)[0];
    }

    /**
     * Converts supported BBC tags to safe HTML.
     *
     * Text and attribute values are HTML-escaped. Links are limited to HTTP(S)
     * and relative URLs; unsafe schemes and protocol-relative URLs are rejected.
     */
    private function bbcToHtml(string $source): string
    {
        $offset = 0;

        return $this->parseBbc($source, $offset, null, true)[0];
    }

    /**
     * @return array{0: string, 1: bool} Rendered content and whether a closing tag was found.
     */
    private function parseBbc(string $source, int &$offset, ?string $closingTag, bool $html): array
    {
        $result = '';
        $length = strlen($source);
        $pattern = '/\[(\/)?(b|i|u|ul|li|br|url)(?:=([^\]]*))?\]/i';

        while ($offset < $length) {
            $matched = preg_match($pattern, $source, $matches, PREG_OFFSET_CAPTURE, $offset);

            if ($matched !== 1) {
                $result .= $this->renderBbcText(substr($source, $offset), $html);
                $offset = $length;

                return [$result, false];
            }

            $token = $matches[0][0];
            $tokenOffset = $matches[0][1];
            $result .= $this->renderBbcText(substr($source, $offset, $tokenOffset - $offset), $html);
            $offset = $tokenOffset + strlen($token);

            $isClosing = $matches[1][0] === '/';
            $tag = strtolower($matches[2][0]);
            $hasArgument = isset($matches[3]) && $matches[3][1] !== -1;
            $argument = $hasArgument ? trim($matches[3][0]) : null;

            if (($tag !== 'url' && $hasArgument) || ($tag === 'br' && $isClosing)) {
                $result .= $this->renderBbcText($token, $html);
                continue;
            }

            if ($isClosing) {
                if ($tag === $closingTag) {
                    return [$result, true];
                }

                $result .= $this->renderBbcText($token, $html);
                continue;
            }

            if ($tag === 'br') {
                $result .= $html ? '<br>' : ' ';
                continue;
            }

            [$content, $closed] = $this->parseBbc($source, $offset, $tag, $html);

            if (!$closed) {
                $result .= $this->renderBbcText($token, $html) . $content;
                return [$result, false];
            }

            if ($tag === 'url') {
                if ($html) {
                    $url = $argument ?? trim(strip_tags($content));
                    $result .= $this->renderBbcLink($url, $content, $argument === null);
                } else {
                    $result .= $content;
                }

                continue;
            }

            if (!$html) {
                $result .= $content;
                continue;
            }

            $element = match ($tag) {
                'b' => 'strong',
                'i' => 'em',
                'u' => 'u',
                'ul' => 'ul',
                'li' => 'li',
                default => throw new \LogicException(sprintf('Unsupported BBC tag [%s].', $tag)),
            };

            $result .= '<' . $element . '>' . $content . '</' . $element . '>';
        }

        return [$result, false];
    }

    private function renderBbcText(string $text, bool $html): string
    {
        return $html
            ? htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            : $text;
    }

    private function renderBbcLink(string $url, string $content, bool $useContentAsLabel): string
    {
        $href = $useContentAsLabel
            ? trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : $url;

        if (!$this->isSafeBbcUrl($href)) {
            return $content;
        }

        $escapedUrl = htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $label = $useContentAsLabel ? htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $content;

        return '<a href="' . $escapedUrl . '" target="_blank" rel="noopener noreferrer">'
            . $label
            . '</a>';
    }

    private function isSafeBbcUrl(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20]/', $url) === 1 || str_contains($url, '\\')) {
            return false;
        }

        if (str_starts_with($url, '//')) {
            return false;
        }

        if (preg_match('/^https?:\/\//i', $url) === 1) {
            $parts = parse_url($url);

            return is_array($parts) && isset($parts['host']) && $parts['host'] !== '';
        }

        // Relative paths, query strings and fragments are allowed; URI schemes are not.
        return preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) !== 1;
    }
}
