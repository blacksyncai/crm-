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
            }])->connectTimeout(5)->timeout(15)->get($url);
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

        return ['path' => null, 'content' => Crypt::encryptString(base64_encode($body)), 'mime' => $mime];
    }

    public function company(int $id): void
    {
        $existing = DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $id)->first();
        if ($existing && in_array($existing->source, ['manual', 'removed'])) {
            return;
        }
        $profile = app(LeadProfileRepository::class)->getModel()->newQuery()->where('organization_id', $id)->first();
        $website = $profile?->data['website'] ?? null;
        $domain = $this->host($website) ?? DB::table('workspace_blacksync_fits')->where('organization_id', $id)->value('website');
        if (! $domain) {
            throw new \RuntimeException('Add a verified company website before enrichment.');
        }
        // A favicon is a company asset, never a personal profile photo.
        [$bytes,$url] = $this->download('https://'.$domain.'/favicon.ico');
        $asset = $this->store($bytes);
        DB::table('workspace_assets')->updateOrInsert(['entity_type' => 'organization', 'entity_id' => $id], $asset + ['source' => 'favicon', 'status' => 'ready', 'source_url' => $url, 'error' => null, 'resolved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }
}
