<?php

declare(strict_types=1);

namespace MauticPlugin\RemoteContentBundle\EventListener;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailBuilderEvent;
use Mautic\EmailBundle\Event\EmailSendEvent;
use MauticPlugin\RemoteContentBundle\Integration\Config;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class EmailSubscriber implements EventSubscriberInterface
{
    private const TOKEN_PATTERN = '/(?:\{remotecontent=([^}]+)\}|remotecontent=([^\s<>"\']+))/i';
    private const CACHE_DIR_NAME = 'mautic_remotecontent_cache';

    /**
     * @var array<string, string>
     */
    private array $contentCache = [];

    public function __construct(
        private Config $config
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_BUILD   => ['onEmailBuild', 0],
            EmailEvents::EMAIL_ON_SEND    => ['onEmailGenerate', 0],
            EmailEvents::EMAIL_ON_DISPLAY => ['onEmailGenerate', 0],
        ];
    }

    public function onEmailBuild(EmailBuilderEvent $event): void
    {
        $event->addToken(
            '{remotecontent=https://example.com/path/to/content?format=html}',
            'Remote content URL token'
        );
    }

    public function onEmailGenerate(EmailSendEvent $event): void
    {
        $content = (string) $event->getContent();

        if (stripos($content, 'remotecontent=') === false) {
            return;
        }

        $event->setContent($this->replaceTokens($content));
    }

    private function replaceTokens(string $content): string
    {
        $replaced = preg_replace_callback(
            self::TOKEN_PATTERN,
            function (array $matches): string {
                $url = $matches[1] ?: ($matches[2] ?? '');
                $url = html_entity_decode(trim((string) $url), ENT_QUOTES | ENT_HTML5);

                return $this->fetchRemoteContent($url);
            },
            $content
        );

        return is_string($replaced) ? $replaced : $content;
    }

    private function fetchRemoteContent(string $url): string
    {
        if (isset($this->contentCache[$url])) {
            return $this->contentCache[$url];
        }

        $cachedContent = $this->readPersistentCache($url);
        if ($cachedContent !== null) {
            return $this->contentCache[$url] = $cachedContent;
        }

        if (!$this->isAllowedUrl($url)) {
            error_log(sprintf('[RemoteContentBundle] Rejected URL: %s', $url));
            return $this->contentCache[$url] = sprintf('<!-- RemoteContent rejected URL: %s -->', htmlspecialchars($url, ENT_QUOTES | ENT_HTML5));
        }

        $content = $this->fetchWithCurl($url);

        if ($content === null) {
            $content = $this->fetchWithStreams($url);
        }

        if ($content === null) {
            error_log(sprintf('[RemoteContentBundle] Failed fetching URL: %s', $url));
            return $this->contentCache[$url] = sprintf('<!-- RemoteContent fetch failed: %s -->', htmlspecialchars($url, ENT_QUOTES | ENT_HTML5));
        }

        $normalizedContent = $this->normalizeRemoteContent($content);
        $this->writePersistentCache($url, $normalizedContent);

        return $this->contentCache[$url] = $normalizedContent;
    }

    private function isAllowedUrl(string $url): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return $scheme === 'https';
    }

    private function fetchWithCurl(string $url): ?string
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $handle = curl_init($url);

        if ($handle === false) {
            return null;
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml',
                'User-Agent: RemoteContentBundle/1.0',
            ],
        ]);

        $body = curl_exec($handle);
        $httpCode = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($body === false || $httpCode >= 400) {
            if ($error !== '') {
                error_log(sprintf('[RemoteContentBundle] cURL error: %s', $error));
            }
            if ($httpCode >= 400) {
                error_log(sprintf('[RemoteContentBundle] HTTP error %d for URL: %s', $httpCode, $url));
            }

            return null;
        }

        return is_string($body) ? $body : null;
    }

    private function fetchWithStreams(string $url): ?string
    {
        if (!ini_get('allow_url_fopen')) {
            return null;
        }

        $context = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 10,
                'ignore_errors' => true,
                'header'        => implode("\r\n", [
                    'Accept: text/html,application/xhtml+xml',
                    'User-Agent: RemoteContentBundle/1.0',
                ]),
            ],
        ]);

        $body = @file_get_contents($url, false, $context);

        return is_string($body) ? $body : null;
    }

    private function normalizeRemoteContent(string $content): string
    {
        $trimmed = trim($content);

        if ($trimmed === '') {
            return '';
        }

        $decoded = json_decode($trimmed, true);

        if (is_array($decoded) && isset($decoded['html']) && is_string($decoded['html'])) {
            $trimmed = $decoded['html'];
        }

        return html_entity_decode(stripslashes($trimmed), ENT_QUOTES | ENT_HTML5);
    }

    private function readPersistentCache(string $url): ?string
    {
        if (!$this->isPersistentCacheEnabled() || $this->getPersistentCacheTtl() <= 0) {
            return null;
        }

        $cacheFile = $this->getCacheFilePath($url);

        if (!is_file($cacheFile)) {
            return null;
        }

        if ((time() - filemtime($cacheFile)) > $this->getPersistentCacheTtl()) {
            @unlink($cacheFile);
            return null;
        }

        $content = @file_get_contents($cacheFile);

        return is_string($content) ? $content : null;
    }

    private function writePersistentCache(string $url, string $content): void
    {
        if (!$this->isPersistentCacheEnabled() || $this->getPersistentCacheTtl() <= 0 || $content === '') {
            return;
        }

        $cacheDir = $this->getCacheDirectory();

        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
            return;
        }

        @file_put_contents($this->getCacheFilePath($url), $content, LOCK_EX);
    }

    private function getCacheDirectory(): string
    {
        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . self::CACHE_DIR_NAME;
    }

    private function getCacheFilePath(string $url): string
    {
        return $this->getCacheDirectory() . DIRECTORY_SEPARATOR . hash('sha256', $url) . '.cache';
    }

    private function isPersistentCacheEnabled(): bool
    {
        $settings = $this->getFeatureSettings();

        return array_key_exists('cache_enabled', $settings) ? (bool) $settings['cache_enabled'] : true;
    }

    private function getPersistentCacheTtl(): int
    {
        $settings = $this->getFeatureSettings();
        $ttl = isset($settings['cache_ttl']) ? (int) $settings['cache_ttl'] : 600;

        return max(0, $ttl);
    }

    /**
     * @return array<string, mixed>
     */
    private function getFeatureSettings(): array
    {
        try {
            if (!$this->config->isPublished()) {
                return [];
            }

            $settings = $this->config->getFeatureSettings();

            return is_array($settings) ? $settings : [];
        } catch (\Throwable $exception) {
            error_log(sprintf('[RemoteContentBundle] Failed reading integration settings: %s', $exception->getMessage()));

            return [];
        }
    }
}
