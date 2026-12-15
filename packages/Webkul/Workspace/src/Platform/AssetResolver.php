<?php

namespace Webkul\Workspace\Platform;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Repositories\LeadProfileRepository;
use Webkul\Workspace\Services\WebsiteScanner;

/** Public DNS is checked and pinned on every hop; reads are bounded before decoding. */
class AssetResolver extends WebsiteScanner
{
    public function download(string $url): array
    {
        for ($hop = 0; $hop < 4; $hop++) {
            $p = parse_url($url);
            $host = strtolower($p['host'] ?? '');
            if (($p['scheme'] ?? '') !== 'https' || ! $this->usable($host) || isset($p['user']) || isset($p['pass']) || (! empty($p['port']) && $p['port'] !== 443)) {
                throw new \RuntimeException('Only public HTTPS assets are allowed.');
            }
            $ip = $this->publicAddress($host);
            $response = Http::withOptions(['allow_redirects' => false, 'stream' => true, 'curl' => [CURLOPT_RESOLVE => [$host.':443:'.$ip]], 'on_headers' => function ($r) {
                if ((int) $r->getHeaderLine('Content-Length') > 2097152) {
                    throw new \RuntimeException('Asset too large.');
                }
            }])->connectTimeout(3)->timeout(8)->get($url);
            if ($response->redirect()) {
                $location = $response->header('Location');
                $response->toPsrResponse()->getBody()->close();
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location ?? ''));

                continue;
            }
            if (! $response->successful()) {
                throw new \RuntimeException('Image unavailable.');
            }
            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            try {
                while (! $stream->eof()) {
                    $body .= $stream->read(16384);
                    if (strlen($body) > 2097152) {
                        throw new \RuntimeException('Asset too large.');
                    }
                }
            } finally {
                $stream->close();
            }

            return [$body, $url];
        }throw new \RuntimeException('Asset redirected too many times.');
    }

    public function store(string $body): array
    {
        if (strlen($body) > 2097152) {
            throw new \RuntimeException('Maximum image size is 2 MB.');
        }
        $info = @getimagesizefromstring($body);
        $mime = $info['mime'] ?? '';
        if (! $info || ! in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/x-icon', 'image/vnd.microsoft.icon']) || $info[0] > 4096 || $info[1] > 4096) {
            throw new \RuntimeException('Use a raster image up to 4096 × 4096 pixels. SVG and HTML are not accepted.');
        }

        if ($info[0] > 256 || $info[1] > 256) {
            if (! function_exists('imagecreatefromstring')) {
                throw new \RuntimeException('Image processing is unavailable. Use an image up to 256 pixels.');
            }
            $original = @imagecreatefromstring($body);
            if (! $original) {
                throw new \RuntimeException('The image could not be decoded safely.');
            }
            $ratio = min(256 / $info[0], 256 / $info[1]);
            $width = max(1, (int) round($info[0] * $ratio));
            $height = max(1, (int) round($info[1] * $ratio));
            $thumbnail = imagecreatetruecolor($width, $height);
            try {
                imagealphablending($thumbnail, false);
                imagesavealpha($thumbnail, true);
                imagecopyresampled($thumbnail, $original, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
                ob_start();
                try {
                    imagepng($thumbnail);
                    $body = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                $mime = 'image/png';
            } finally {
                imagedestroy($original);
                imagedestroy($thumbnail);
            }
        }

        return ['checksum' => hash('sha256', $body), 'path' => null, 'content' => Crypt::encryptString(base64_encode($body)), 'mime' => $mime];
    }

    public function company(int $id): void
    {
        $existing = DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $id)->first();
        if ($existing && in_array($existing->source, ['manual', 'removed'])) {
            return;
        }
        $profile = app(LeadProfileRepository::class)->getModel()->newQuery()->where('organization_id', $id)->first();
        $domain = $this->host($profile?->data['website'] ?? $profile?->domain)
            ?? $this->host(DB::table('workspace_blacksync_fits')->where('organization_id', $id)->value('website'));
        if (! $domain) {
            throw new \RuntimeException('Add a verified company website before enrichment.');
        }
        $candidates = [];
        try {
            [$html, $homepage] = $this->download('https://'.$domain.'/');
            $candidates = array_slice($this->candidates($html, $homepage), 0, 3);
        } catch (\Throwable) {
            // A site's homepage can reject crawlers while its public icon remains available.
        }
        $candidates[] = ['url' => 'https://'.$domain.'/favicon.ico', 'source' => 'favicon'];
        foreach (array_slice($candidates, 0, 4) as $candidate) {
            try {
                [$bytes, $url] = $this->download($candidate['url']);
                $asset = $this->store($bytes);
            } catch (\Throwable) {
                continue;
            }
            DB::transaction(function () use ($id, $asset, $url, $candidate) {
                $current = DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $id)->lockForUpdate()->first();
                if ($current && in_array($current->source, ['manual', 'removed'])) {
                    return;
                }
                DB::table('workspace_assets')->updateOrInsert(['entity_type' => 'organization', 'entity_id' => $id], $asset + ['source' => $candidate['source'], 'status' => 'ready', 'source_url' => mb_substr($url, 0, 2000), 'error' => null, 'resolved_at' => now(), 'created_at' => $current?->created_at ?? now(), 'updated_at' => now()]);
            });

            return;
        }
        throw new \RuntimeException('No verified company image was available.');
    }

    public function candidates(string $html, string $homepage): array
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $items = [];
            foreach ($xpath->query('//link[@href]') as $link) {
                $rel = strtolower($link->getAttribute('rel'));
                if (str_contains($rel, 'apple-touch-icon') || preg_match('/(?:^|\s)icon(?:\s|$)/', $rel)) {
                    $items[] = ['url' => $link->getAttribute('href'), 'source' => 'website_icon', 'priority' => str_contains($rel, 'apple-touch') ? 100 : 70];
                }
            }
            foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
                $json = json_decode($script->textContent, true);
                $records = isset($json['@graph']) ? $json['@graph'] : (array_is_list($json ?? []) ? $json : [$json]);
                foreach ($records ?? [] as $record) {
                    if (! is_array($record)) {
                        continue;
                    }
                    $logo = $record['logo'] ?? null;
                    $url = is_string($logo) ? $logo : (is_array($logo) ? ($logo['url'] ?? $logo['contentUrl'] ?? null) : null);
                    if (is_string($url)) {
                        $items[] = ['url' => $url, 'source' => 'website_logo', 'priority' => 110];
                    }
                }
            }
            usort($items, fn ($a, $b) => $b['priority'] <=> $a['priority']);
            $unique = [];
            foreach ($items as $item) {
                $url = (string) UriResolver::resolve(new Uri($homepage), new Uri($item['url']));
                if (str_starts_with($url, 'https://') && strlen($url) <= 2000 && ! isset($unique[$url])) {
                    $unique[$url] = ['url' => $url, 'source' => $item['source']];
                }
            }

            return array_values($unique);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
