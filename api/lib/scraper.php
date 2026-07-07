<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

final class ChamplainScraper
{
    private const BASE_URL = 'https://www.champlain.ca';

    private array $errors = [];
    private bool $usedDemoFallback = false;
    private int $timeoutSeconds;
    private string $userAgent;
    private bool $demoFallback;

    public function __construct(array $config)
    {
        $scraperConfig = $config['scraper'] ?? [];
        $this->timeoutSeconds = (int) ($scraperConfig['timeout_seconds'] ?? 20);
        $this->userAgent = (string) ($scraperConfig['user_agent'] ?? 'ChamplainPwaDemo/1.0');
        $this->demoFallback = (bool) ($scraperConfig['demo_fallback'] ?? true);
    }

    public function fetchAll(): array
    {
        $items = [];

        foreach ([
            'news' => fn (): array => $this->parseNews(),
            'events' => fn (): array => $this->parseEvents(),
            'jobs' => fn (): array => $this->parseJobs(),
        ] as $category => $parser) {
            try {
                $items = array_merge($items, $parser());
            } catch (Throwable $exception) {
                $this->errors[] = $category . ': ' . $exception->getMessage();
            }
        }

        $items = $this->dedupe($items);

        if ($items === [] && $this->demoFallback) {
            $this->usedDemoFallback = true;
            return demo_feed_items();
        }

        return $items;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function usedDemoFallback(): bool
    {
        return $this->usedDemoFallback;
    }

    private function parseNews(): array
    {
        $url = self::BASE_URL . '/fr/gouvernement-et-conseil/nouvelles';
        $xpath = $this->xpathForUrl($url);
        $rows = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " view-news-list-view ")]//div[contains(concat(" ", normalize-space(@class), " "), " views-row ")]');
        $items = $this->itemsFromRows($xpath, $rows, 'news', './/h3//a', './/time');

        return $items ?: $this->itemsFromLinksByPath($xpath, 'news', '/fr/gouvernement-et-conseil/nouvelles/');
    }

    private function parseEvents(): array
    {
        $url = self::BASE_URL . '/fr/communaute-et-loisirs/calendrier-des-activites-et-evenements';
        $xpath = $this->xpathForUrl($url);
        $rows = $xpath->query('//*[@data-calendar-list-result]');
        $items = $this->itemsFromRows($xpath, $rows, 'events', './/div[contains(concat(" ", normalize-space(@class), " "), " views-field-title ")]//a | .//h3//a | .//a', './/time');

        return $items ?: $this->itemsFromLinksByPath($xpath, 'events', '/fr/communaute-et-loisirs/evenements/');
    }

    private function parseJobs(): array
    {
        $url = self::BASE_URL . '/fr/gouvernement-et-conseil/carriere-et-benevolat';
        $xpath = $this->xpathForUrl($url);
        $rows = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " view-job-opportunities-list-view ")]//div[contains(concat(" ", normalize-space(@class), " "), " views-row ")]');
        $items = $this->itemsFromRows($xpath, $rows, 'jobs', './/h3//a | .//div[contains(concat(" ", normalize-space(@class), " "), " views-field-title ")]//a', './/time');

        return $items ?: $this->itemsFromLinksByPath($xpath, 'jobs', '/fr/gouvernement-et-conseil/carriere-et-benevolat/');
    }

    private function xpathForUrl(string $url): DOMXPath
    {
        $html = $this->fetchUrl($url);
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();

        if (!$loaded) {
            throw new RuntimeException('HTML illisible: ' . $url);
        }

        return new DOMXPath($dom);
    }

    private function fetchUrl(string $url): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => $this->timeoutSeconds,
                'header' => "User-Agent: {$this->userAgent}\r\nAccept-Language: fr-CA,fr;q=0.9,en;q=0.6\r\n",
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $html = @file_get_contents($url, false, $context);
        if (!is_string($html) || $html === '') {
            throw new RuntimeException('Téléchargement impossible: ' . $url);
        }

        return $html;
    }

    private function itemsFromRows(DOMXPath $xpath, DOMNodeList|false $rows, string $category, string $linkQuery, string $timeQuery): array
    {
        if (!$rows instanceof DOMNodeList) {
            return [];
        }

        $items = [];

        foreach ($rows as $row) {
            $link = $this->firstNode($xpath, $linkQuery, $row);
            if (!$link instanceof DOMElement) {
                continue;
            }

            $title = normalize_text($link->textContent);
            $href = $link->getAttribute('href');
            if ($title === '' || $href === '') {
                continue;
            }

            $time = $this->firstNode($xpath, $timeQuery, $row);
            $publishedAt = null;
            if ($time instanceof DOMElement) {
                $publishedAt = parse_datetime_value($time->getAttribute('datetime')) ?? parse_datetime_value($time->textContent);
            }

            $items[] = $this->makeItem($category, $title, absolute_url($href, self::BASE_URL), $publishedAt);
        }

        return $items;
    }

    private function itemsFromLinksByPath(DOMXPath $xpath, string $category, string $path): array
    {
        $links = $xpath->query('//a[contains(@href, "' . $path . '")]');
        if (!$links instanceof DOMNodeList) {
            return [];
        }

        $items = [];

        foreach ($links as $link) {
            if (!$link instanceof DOMElement) {
                continue;
            }

            $title = normalize_text($link->textContent);
            $url = absolute_url($link->getAttribute('href'), self::BASE_URL);

            if ($title === '' || rtrim($url, '/') === rtrim(self::BASE_URL . $path, '/')) {
                continue;
            }

            $items[] = $this->makeItem($category, $title, $url, null);
        }

        return $items;
    }

    private function firstNode(DOMXPath $xpath, string $query, DOMNode $context): ?DOMNode
    {
        $nodes = $xpath->query($query, $context);
        if (!$nodes instanceof DOMNodeList || $nodes->length === 0) {
            return null;
        }

        return $nodes->item(0);
    }

    private function makeItem(string $category, string $title, string $url, ?string $publishedAt): array
    {
        $sourceId = make_source_id($category, $url, $title);

        return [
            'category' => $category,
            'source_id' => $sourceId,
            'title' => $title,
            'url' => $url,
            'published_at' => $publishedAt,
            'content_hash' => hash('sha256', implode('|', [
                $category,
                $url,
                $title,
                $publishedAt ?? '',
            ])),
        ];
    }

    private function dedupe(array $items): array
    {
        $unique = [];

        foreach ($items as $item) {
            if (!isset($unique[$item['source_id']])) {
                $unique[$item['source_id']] = $item;
            }
        }

        return array_values($unique);
    }
}
