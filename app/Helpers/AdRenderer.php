<?php

declare(strict_types=1);

namespace ReelZy\Helpers;

/**
 * Safely normalizes, validates, and renders admin-configured advertisement snippets.
 *
 * - Prevents unclosed/self-closing tags (<script/>, <iframe/>, missing </script>, stray </div>)
 *   from swallowing the rest of the page.
 * - Isolates document.write(), Adsterra atOptions, full HTML documents, and <style> blocks
 *   inside a friendly (non-sandboxed, same-origin) <iframe> on public pages so they cannot
 *   wipe out the document or overwrite each other's global atOptions while still preserving
 *   real origin/referrer for genuine ad delivery.
 * - Keeps Google AdSense, native banners, social bars/popunders, direct <iframe>s, and
 *   standard HTML image banners inline as required by those ad networks.
 * - Upgrades protocol-relative src="//..." / href="//..." URLs to https:// so real ad CDNs
 *   load properly on plain HTTP hosts as well as HTTPS.
 */
final class AdRenderer
{
    private const RAW_TEXT_TAGS = ['script', 'style', 'iframe', 'textarea', 'title', 'noscript'];
    private const STRIP_LAYOUT_TAGS = ['html', 'head', 'body', 'main', 'aside', 'section', 'header', 'footer'];
    private const TRACKED_CONTAINERS = ['div', 'ins', 'a', 'span', 'form', 'figure', 'center', 'p', 'table', 'ul', 'ol'];

    /**
     * Validate ad code before saving in the Admin Panel.
     * Returns an array with:
     *   - error:   blocking error message (or null if acceptable)
     *   - warning: non-blocking notice shown after saving (or null)
     *   - code:    normalized code (only upgrades trivial self-closing <iframe/>/<script/> issues;
     *              keeps valid ad network code untouched)
     *
     * @return array{error: ?string, warning: ?string, code: string}
     */
    public static function validate(string $rawCode): array
    {
        $code = trim($rawCode);
        if ($code === '') {
            return ['error' => 'Please enter the HTML/JavaScript ad code.', 'warning' => null, 'code' => ''];
        }

        // Detect accidentally pasted plain URL (e.g. a Direct Link instead of an embed snippet)
        if (preg_match('#^https?://\S+$#i', $code) === 1) {
            return [
                'error'   => 'You pasted a plain URL instead of an ad embed code. Paste the full HTML/JS snippet from your ad network (for example <script>...</script>, <iframe>...</iframe>, or <a href="..."><img ...></a>).',
                'warning' => null,
                'code'    => $code,
            ];
        }

        // Detect accidentally HTML-entity-escaped tags (&lt;script&gt;...&lt;/script&gt;)
        if (!str_contains($code, '<') && preg_match('/&lt;\s*(?:script|iframe|ins|div|a|img)\b/i', $code) === 1) {
            return [
                'error'   => 'The pasted code appears HTML-escaped (&lt;script&gt; instead of <script>). Please copy the raw HTML/JS tag directly from your ad network dashboard.',
                'warning' => null,
                'code'    => $code,
            ];
        }

        $scan = self::scanInline($code);
        if ($scan['unclosed_raw'] !== []) {
            $missing = implode(', ', array_unique($scan['unclosed_raw']));
            return [
                'error'   => "Your ad code is incomplete — missing closing tag ({$missing}). An unclosed tag hides the rest of the page. Please paste the complete snippet from your ad network.",
                'warning' => null,
                'code'    => $code,
            ];
        }

        $warnings = [];
        if ($scan['fixed_self_closing']) {
            $warnings[] = 'Self-closing <iframe/> or <script/> syntax was automatically converted to a standard closing tag so it cannot hide page content.';
        }
        if (self::shouldIsolateInIframe($code)) {
            $warnings[] = 'This snippet uses atOptions, document.write(), or custom CSS — ReelZy will automatically isolate it in a safe frame so it cannot clear the page or conflict with other ad slots.';
        }

        return [
            'error'   => null,
            'warning' => $warnings !== [] ? implode(' ', $warnings) : null,
            'code'    => $code,
        ];
    }

    /**
     * Render one active advertisement unit safely for a public page.
     *
     * @param array<string, mixed> $ad
     */
    public static function renderUnit(array $ad): string
    {
        $id = (int) ($ad['id'] ?? 0);
        $raw = trim((string) ($ad['ad_code'] ?? ''));
        if ($raw === '') {
            return '';
        }

        if (self::shouldIsolateInIframe($raw)) {
            $dims = self::extractDimensions($raw);
            $w = $dims['width'];
            $h = $dims['height'];

            $doc = self::buildIframeDocument($raw, true);
            $srcdocAttr = htmlspecialchars($doc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            $attrs = [
                'class="rz-ad-frame"',
                'data-ad-frame="1"',
                'scrolling="no"',
                'title="Advertisement"',
                'referrerpolicy="no-referrer-when-downgrade"',
            ];
            $style = ['display:block', 'border:0', 'margin:0 auto', 'background:transparent', 'overflow:hidden'];
            if ($w > 0) {
                $attrs[] = 'width="' . $w . '"';
                $attrs[] = 'data-ad-w="' . $w . '"';
                $style[] = 'width:' . $w . 'px';
            } else {
                $style[] = 'width:100%';
            }
            if ($h > 0) {
                $attrs[] = 'height="' . $h . '"';
                $attrs[] = 'data-ad-h="' . $h . '"';
                $style[] = 'height:' . $h . 'px';
            } else {
                $attrs[] = 'height="1"';
                $style[] = 'height:1px';
            }
            $attrs[] = 'style="' . implode(';', $style) . '"';
            $attrs[] = 'srcdoc="' . $srcdocAttr . '"';

            return '<div class="rz-ad-unit rz-ad-unit-framed" data-ad-id="' . $id . '">'
                . '<iframe ' . implode(' ', $attrs) . '></iframe>'
                . '</div>';
        }

        $safeInline = self::prepareForInline($raw);
        if (trim($safeInline) === '') {
            return '';
        }

        return '<div class="rz-ad-unit" data-ad-id="' . $id . '">' . $safeInline . '</div>';
    }

    /**
     * Build a standalone HTML document for the isolated admin preview or public friendly iframe.
     */
    public static function buildIframeDocument(string $rawCode, bool $transparent = false): string
    {
        $code = self::upgradeProtocolRelative(trim($rawCode));
        $scan = self::scanInline($code, false);
        $body = $scan['html'];

        // If the snippet was a full HTML document, extract <body>/head styles cleanly inside our wrapper
        $bg = $transparent ? 'transparent' : '#f8f9fb';
        $pad = $transparent ? '0' : '16px';
        $minH = $transparent ? '0' : '120px';

        return '<!doctype html><html lang="en"><head>'
            . '<meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="referrer" content="no-referrer-when-downgrade">'
            . '<style>'
            . 'html,body{margin:0;padding:' . $pad . ';background:' . $bg . ';color:#111;'
            . 'font-family:system-ui,-apple-system,sans-serif;overflow:hidden;min-height:' . $minH . ';}'
            . 'body{display:flex;flex-direction:column;align-items:center;justify-content:center;}'
            . 'img,iframe,video,svg{max-width:100%;border:0;}'
            . '</style>'
            . '</head><body>'
            . $body
            . '</body></html>';
    }

    /**
     * Decide whether an ad snippet must run inside a friendly same-origin iframe.
     */
    public static function shouldIsolateInIframe(string $code): bool
    {
        $lower = strtolower($code);

        // Google AdSense / GAM must remain in the top-level document
        if (str_contains($lower, 'adsbygoogle')
            || str_contains($lower, 'googlesyndication.com')
            || str_contains($lower, 'doubleclick.net')
            || str_contains($lower, 'googletagservices.com')
        ) {
            return false;
        }

        // Adsterra / HighPerformanceFormat banner tags using global atOptions
        if (preg_match('/\batOptions\b/', $code) === 1) {
            return true;
        }

        // Scripts calling document.write / document.writeln / document.open (can wipe the page if run late)
        if (preg_match('/\bdocument\s*\.\s*(?:write(?:ln)?|open)\s*\(/i', $code) === 1) {
            return true;
        }

        // Full HTML documents or inline <style> tags that could override site CSS
        if (preg_match('/<!doctype\b|<\s*(?:html|head|body|style)\b/i', $code) === 1) {
            return true;
        }

        // Inline scripts rewriting document.body directly
        if (preg_match('/\bdocument\s*\.\s*(?:body|documentElement)\s*\.\s*(?:innerHTML|outerHTML)\s*=/i', $code) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Normalize an inline ad snippet so unclosed or stray tags can never break the page layout.
     */
    public static function prepareForInline(string $code): string
    {
        $upgraded = self::upgradeProtocolRelative(trim($code));
        return self::scanInline($upgraded, true)['html'];
    }

    /**
     * Extract explicit banner dimensions (e.g. from Adsterra atOptions or tag attributes).
     *
     * @return array{width: int, height: int}
     */
    public static function extractDimensions(string $code): array
    {
        $width = 0;
        $height = 0;

        if (preg_match('/[\'"]?\bwidth[\'"]?\s*:\s*[\'"]?(\d{2,4})[\'"]?/i', $code, $mw) === 1) {
            $width = (int) $mw[1];
        } elseif (preg_match('/\bwidth\s*=\s*["\']?(\d{2,4})(?:px)?["\']?/i', $code, $mw) === 1) {
            $width = (int) $mw[1];
        }

        if (preg_match('/[\'"]?\bheight[\'"]?\s*:\s*[\'"]?(\d{2,4})[\'"]?/i', $code, $mh) === 1) {
            $height = (int) $mh[1];
        } elseif (preg_match('/\bheight\s*=\s*["\']?(\d{2,4})(?:px)?["\']?/i', $code, $mh) === 1) {
            $height = (int) $mh[1];
        }

        return [
            'width'  => ($width >= 50 && $width <= 1200) ? $width : 0,
            'height' => ($height >= 20 && $height <= 600) ? $height : 0,
        ];
    }

    /**
     * Upgrade protocol-relative URLs in HTML src/href/poster attributes to https://.
     */
    public static function upgradeProtocolRelative(string $code): string
    {
        return preg_replace(
            '/(\b(?:src|href|poster)\s*=\s*["\'])\/\/([a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9-]+)+)/i',
            '$1https://$2',
            $code
        ) ?? $code;
    }

    /**
     * Sequential HTML5-aware scanner that respects raw-text elements (<script>, <style>, <iframe>, etc.)
     * and HTML comments so tags inside JavaScript strings are never misread.
     *
     * @return array{html: string, unclosed_raw: string[], fixed_self_closing: bool}
     */
    private static function scanInline(string $code, bool $stripLayout = true): array
    {
        $len = strlen($code);
        $pos = 0;
        $out = '';
        $stack = [];
        $unclosedRaw = [];
        $fixedSelfClosing = false;

        $tagRegex = '/<(\/)?([a-zA-Z][a-zA-Z0-9:-]*)((?:\s+[^\s>"\'\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*)\s*(\/)?>/sA';

        while ($pos < $len) {
            $lt = strpos($code, '<', $pos);
            if ($lt === false) {
                $out .= substr($code, $pos);
                break;
            }
            if ($lt > $pos) {
                $out .= substr($code, $pos, $lt - $pos);
                $pos = $lt;
            }

            // HTML comment
            if (substr_compare($code, '<!--', $pos, 4) === 0) {
                $end = strpos($code, '-->', $pos + 4);
                if ($end === false) {
                    $unclosedRaw[] = '-->';
                    $out .= substr($code, $pos) . '-->';
                    break;
                }
                $out .= substr($code, $pos, ($end + 3) - $pos);
                $pos = $end + 3;
                continue;
            }

            // DOCTYPE declaration (always stripped when embedding inside a page or our own iframe wrapper)
            if (preg_match('/^<!doctype\b[^>]*>/i', substr($code, $pos, 256), $dm) === 1) {
                $pos += strlen($dm[0]);
                continue;
            }

            // Match an HTML tag anchored at $pos
            if (preg_match($tagRegex, $code, $tm, 0, $pos) !== 1) {
                $out .= '<';
                $pos++;
                continue;
            }

            $fullTag = $tm[0];
            $isClose = ($tm[1] ?? '') === '/';
            $tagOrig = $tm[2];
            $tag = strtolower($tagOrig);
            $attrs = $tm[3] ?? '';
            $selfClose = ($tm[4] ?? '') === '/';
            $nextPos = $pos + strlen($fullTag);

            // Drop outer document/layout tags so an ad snippet cannot close <main>, <aside>, or <body>
            if (in_array($tag, self::STRIP_LAYOUT_TAGS, true)) {
                $pos = $nextPos;
                continue;
            }

            // Raw-text / embedded non-void tags (script, style, iframe, textarea, title, noscript)
            if (in_array($tag, self::RAW_TEXT_TAGS, true)) {
                if ($isClose) {
                    // Stray unmatched closing tag — drop it
                    $pos = $nextPos;
                    continue;
                }
                if ($selfClose) {
                    // In HTML5, <script/> and <iframe/> are NOT self-closing; convert cleanly
                    $fixedSelfClosing = true;
                    $out .= '<' . $tagOrig . $attrs . '></' . $tagOrig . '>';
                    $pos = $nextPos;
                    continue;
                }

                $closePattern = '/<\/' . preg_quote($tag, '/') . '\s*>/i';
                if (preg_match($closePattern, $code, $cm, PREG_OFFSET_CAPTURE, $nextPos) === 1) {
                    $closeStart = (int) $cm[0][1];
                    $closeLen = strlen((string) $cm[0][0]);
                    $inner = substr($code, $nextPos, $closeStart - $nextPos);
                    $out .= $fullTag . $inner . $cm[0][0];
                    $pos = $closeStart + $closeLen;
                } else {
                    $unclosedRaw[] = '</' . $tag . '>';
                    $out .= $fullTag . substr($code, $nextPos) . '</' . $tag . '>';
                    break;
                }
                continue;
            }

            // Balance structural container tags in inline mode
            if ($stripLayout && in_array($tag, self::TRACKED_CONTAINERS, true)) {
                if ($isClose) {
                    $idx = null;
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        if ($stack[$i] === $tag) {
                            $idx = $i;
                            break;
                        }
                    }
                    if ($idx === null) {
                        // Drop stray closing tag (e.g. extra </div>) so it cannot escape .rz-ad-unit
                        $pos = $nextPos;
                        continue;
                    }
                    while (count($stack) > $idx) {
                        $popped = array_pop($stack);
                        $out .= '</' . $popped . '>';
                    }
                    $pos = $nextPos;
                    continue;
                }
                if ($selfClose) {
                    $out .= '<' . $tagOrig . $attrs . '></' . $tagOrig . '>';
                } else {
                    $stack[] = $tag;
                    $out .= $fullTag;
                }
                $pos = $nextPos;
                continue;
            }

            $out .= $fullTag;
            $pos = $nextPos;
        }

        // Close any container tags left open inside the ad snippet
        while ($stack !== []) {
            $out .= '</' . array_pop($stack) . '>';
        }

        return [
            'html'               => $out,
            'unclosed_raw'       => $unclosedRaw,
            'fixed_self_closing' => $fixedSelfClosing,
        ];
    }
}
