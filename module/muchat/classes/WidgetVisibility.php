<?php
/**
 * Muchat for PrestaShop
 *
 * @author    Muchat
 * @copyright Since 2025 Muchat
 * @license   Proprietary. All rights reserved.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MuchatWidgetVisibility
{
    const DEFAULTS = ['audience' => 'all', 'mode' => 'except', 'paths' => []];
    const FRONT = '<front>';
    const MAX_PATTERNS = 100;
    const MAX_LENGTH = 200;

    /**
     * @throws InvalidArgumentException with the 1-based line number as code for an invalid pattern
     */
    public static function fromForm($audience, $mode, $text)
    {
        if (!in_array($audience, ['all', 'members'], true) || !in_array($mode, ['except', 'only'], true)
            || !is_string($text) || strlen($text) > 250000) {
            throw new InvalidArgumentException();
        }
        $paths = [];
        $count = 0;
        foreach (preg_split('/\r\n|\r|\n/', $text) as $index => $line) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }
            $normalized = self::normalizePattern($line);
            if (++$count > self::MAX_PATTERNS || null === $normalized) {
                throw new InvalidArgumentException('Invalid path pattern.', $index + 1);
            }
            // Keep a literal percent encoded so the saved path can be read again without a second decode.
            $pattern = str_replace('%', '%25', $normalized);
            if (!in_array($pattern, $paths, true)) {
                $paths[] = $pattern;
            }
        }

        return ['audience' => $audience, 'mode' => $mode, 'paths' => $paths];
    }

    private static function normalizePattern($pattern)
    {
        if (!is_string($pattern) || '' === $pattern || Tools::strlen($pattern) > self::MAX_LENGTH || false !== strpos($pattern, '://')) {
            return null;
        }
        if (self::FRONT === $pattern) {
            return self::FRONT;
        }
        $path = self::normalizePath($pattern);
        return null !== $path && substr_count($path, '*') <= 2 ? $path : null;
    }

    private static function normalizePath($path)
    {
        if ('' === $path || '/' !== $path[0] || 0 === strpos($path, '//') || preg_match('/%(?![a-f0-9]{2})/i', $path)) {
            return null;
        }
        $path = rawurldecode($path);
        if (!preg_match('//u', $path) || preg_match('~[\x00-\x1f\x7f?#\\\\]|(?:^|/)\.{1,2}(?:/|$)~', $path)) {
            return null;
        }

        return rtrim(preg_replace('~/+~', '/', $path), '/') ?: '/';
    }

    public static function matchesPage(array $rules, $uri, $shopBase)
    {
        if (!in_array($rules['mode'] ?? null, ['only', 'except'], true)
            || !is_array($rules['paths'] ?? null) || count($rules['paths']) > self::MAX_PATTERNS || strlen($uri) > 8192) {
            return false;
        }
        $requestPath = substr($uri, 0, strcspn($uri, '?#'));
        if (false !== strpos($requestPath, '://')) {
            return false;
        }
        $path = self::normalizePath('' === $requestPath ? '/' : $requestPath);
        $base = self::normalizePath($shopBase);
        if (null === $path || null === $base || false !== strpos($path, '*')) {
            return false;
        }
        if ('/' !== $base) {
            if ($path !== $base && 0 !== strpos($path, $base.'/')) {
                return false;
            }
            $path = substr($path, strlen($base)) ?: '/';
        }
        foreach ($rules['paths'] as $pattern) {
            $normalized = self::normalizePattern($pattern);
            if (null === $normalized) {
                return false;
            }
            $quoted = preg_quote(self::FRONT === $normalized ? '/' : $normalized, '~');
            if (preg_match('~^'.str_replace('\*', '.*', $quoted).'$~uD', $path)) {
                return 'only' === $rules['mode'];
            }
        }

        return 'except' === $rules['mode'];
    }
}
