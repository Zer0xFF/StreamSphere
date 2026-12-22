<?php

namespace App\Services;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\UriInterface;
use Throwable;

class M3u8Rewriter
{
    public function rewrite(string $content, string $baseUrl): string
    {
        $trimmedContent = ltrim($content, "\xEF\xBB\xBF \t\r\n");

        if (! str_starts_with($trimmedContent, '#EXTM3U')) {
            return $content;
        }

        try {
            $baseUri = new Uri($baseUrl);
        } catch (Throwable) {
            return $content;
        }

        $parts = preg_split('/(\r\n|\n|\r)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $content;
        }

        for ($i = 0, $count = count($parts); $i < $count; $i += 2) {
            $line = $parts[$i];
            $trimmedLine = trim($line);

            if ($trimmedLine === '') {
                continue;
            }

            if (str_starts_with($trimmedLine, '#')) {
                $parts[$i] = preg_replace_callback(
                    '/\bURI="([^"]+)"/',
                    fn (array $matches): string => 'URI="' . $this->resolveUrl($baseUri, $matches[1]) . '"',
                    $line
                ) ?? $line;

                continue;
            }

            $parts[$i] = $this->resolveUrl($baseUri, $trimmedLine);
        }

        return implode('', $parts);
    }

    private function resolveUrl(UriInterface $baseUri, string $uri): string
    {
        $uri = trim($uri);

        if ($uri === '') {
            return $uri;
        }

        try {
            return (string) UriResolver::resolve($baseUri, new Uri($uri));
        } catch (Throwable) {
            return $uri;
        }
    }
}
