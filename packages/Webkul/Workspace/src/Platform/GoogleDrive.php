<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\Mailboxes;

/**
 * Read-only Google Drive access for one connected Google account: browse My Drive, shared drives and "Shared with
 * me", and read the rows of a Google Sheet, an uploaded CSV or Excel file, or the first table in a Google Doc.
 */
class GoogleDrive
{
    public const KIND = 'drive';

    public const SCOPES = 'openid email profile https://www.googleapis.com/auth/drive.readonly';

    public const FOLDER = 'application/vnd.google-apps.folder';

    public const SHEET = 'application/vnd.google-apps.spreadsheet';

    public const DOC = 'application/vnd.google-apps.document';

    /** File types a list can come from, and what each is called on screen. */
    public const LISTS = [
        self::SHEET => 'Google Sheet',
        'text/csv' => 'CSV',
        'text/tab-separated-values' => 'TSV',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'Excel',
        'application/vnd.ms-excel' => 'Excel',
        self::DOC => 'Google Doc',
    ];

    /** The most rows read from one file, so a huge sheet cannot stall the workspace. */
    public const MAX_ROWS = 20000;

    protected const API = 'https://www.googleapis.com/drive/v3';

    protected const FIELDS = 'id,name,mimeType,modifiedTime,version,size,parents,driveId,webViewLink,owners(displayName)';

    /** A Drive or Sheets GET that gets a fresh token once when Google says the old one expired. */
    public function get(Connection $account, string $url, array $query = []): Response
    {
        $response = Http::withToken(app(Mailboxes::class)->token($account))->timeout(40)->get($url, $query);
        if ($response->status() === 401) {
            $response = Http::withToken(app(Mailboxes::class)->token($account, true))->timeout(40)->get($url, $query);
        }

        return $response;
    }

    /** What went wrong, in words the person can act on. Never includes the response body. */
    public function explain(Response $response): string
    {
        $reason = app(Mailboxes::class)->googleReason($response);
        $api = str_contains((string) $response->effectiveUri(), 'sheets.googleapis.com') ? 'Google Sheets API' : 'Google Drive API';

        return match (true) {
            in_array($reason, ['accessNotConfigured', 'SERVICE_DISABLED'], true) => 'The '.$api.' is turned off in the Google Cloud project behind this CRM\'s Google sign-in. Turn on "'.$api.'" there, then press Sync now.',
            in_array($reason, ['insufficientPermissions', 'PERMISSION_DENIED', 'ACCESS_TOKEN_SCOPE_INSUFFICIENT'], true) => 'Google did not grant access to this file. Reconnect Google Drive and allow "See and download all your Google Drive files", or ask the file\'s owner to share it with you.',
            $response->status() === 404 || $reason === 'notFound' => 'This file was deleted, moved to the trash, or is no longer shared with the connected Google account.',
            $response->status() === 401 => 'Google sign-in for Drive expired. Reconnect it.',
            in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'RESOURCE_EXHAUSTED'], true) || $response->status() === 429 => 'Google is rate limiting requests. It will retry on its own.',
            in_array($reason, ['exportSizeLimitExceeded'], true) => 'This file is too large for Google to export. Split it, or save it as a Google Sheet.',
            default => 'Google Drive answered '.$response->status().' ('.$reason.').',
        };
    }

    protected function fail(Response $response): never
    {
        throw new IntegrationException($this->explain($response));
    }

    /**
     * One folder's folders and list files, or a search across everything the account can see.
     *
     * @param  string  $where  'root', 'shared' (shared with me), 'drive:<id>' (a shared drive's top level) or a folder id
     */
    public function browse(Connection $account, string $where = 'root', ?string $search = null, ?string $page = null): array
    {
        $types = collect(array_keys(self::LISTS))->push(self::FOLDER)->unique()->map(fn ($t) => "mimeType = '".$t."'")->implode(' or ');
        $q = ['trashed = false', '('.$types.')'];
        $query = ['fields' => 'nextPageToken,files('.self::FIELDS.')', 'pageSize' => 100, 'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true', 'orderBy' => 'folder,name_natural'];
        if ($search !== null && trim($search) !== '') {
            $q[] = "name contains '".$this->quote(trim($search))."'";
            $query['corpora'] = 'allDrives';
            $query['orderBy'] = 'modifiedTime desc';
        } elseif ($where === 'shared') {
            $q[] = 'sharedWithMe = true';
            $query['orderBy'] = 'folder,modifiedTime desc';
        } elseif (str_starts_with($where, 'drive:')) {
            $drive = substr($where, 6);
            $q[] = "'".$this->quote($drive)."' in parents";
            $query += ['corpora' => 'drive', 'driveId' => $drive];
        } else {
            $q[] = "'".$this->quote($where === '' ? 'root' : $where)."' in parents";
        }
        $query['q'] = implode(' and ', $q);
        if ($page) {
            $query['pageToken'] = $page;
        }
        $response = $this->get($account, self::API.'/files', $query);
        if (! $response->successful()) {
            $this->fail($response);
        }

        return ['files' => array_map(fn ($f) => $this->present($f), $response->json('files') ?? []), 'next' => $response->json('nextPageToken')];
    }

    /** Shared drives (team drives) the account belongs to. */
    public function drives(Connection $account): array
    {
        $response = $this->get($account, self::API.'/drives', ['pageSize' => 100, 'fields' => 'drives(id,name)']);
        if (! $response->successful()) {
            return [];
        }

        return array_map(fn ($d) => ['id' => 'drive:'.$d['id'], 'name' => $d['name']], $response->json('drives') ?? []);
    }

    public function file(Connection $account, string $id): array
    {
        $response = $this->get($account, self::API.'/files/'.rawurlencode($id), ['fields' => self::FIELDS, 'supportsAllDrives' => 'true']);
        if (! $response->successful()) {
            $this->fail($response);
        }

        return $this->present($response->json());
    }

    /** The list files directly inside a folder (for folder sources), newest first. */
    public function listFiles(Connection $account, string $folder): array
    {
        $files = [];
        $page = null;
        do {
            $result = $this->browse($account, $folder, null, $page);
            $files = array_merge($files, array_filter($result['files'], fn ($f) => $f['kind'] === 'list'));
            $page = $result['next'];
        } while ($page && count($files) < 200);

        return $files;
    }

    /** The tabs of a Google Sheet, so a person can pick which one holds the list. */
    public function tabs(Connection $account, string $id): array
    {
        $response = $this->get($account, 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($id), ['fields' => 'sheets.properties(title,gridProperties.rowCount)']);
        if (! $response->successful()) {
            $this->fail($response);
        }

        return array_map(fn ($s) => $s['properties']['title'], $response->json('sheets') ?? []);
    }

    /**
     * Every row of a list file as arrays of strings, header row first. Blank rows are dropped.
     *
     * @param  array  $file  As returned by file() or browse()
     */
    public function rows(Connection $account, array $file, ?string $tab = null): array
    {
        $mime = $file['mime'];
        if ($mime === self::SHEET) {
            $range = $tab !== null && $tab !== '' ? "'".str_replace("'", "''", $tab)."'" : null;
            if ($range === null) {
                $range = "'".str_replace("'", "''", $this->tabs($account, $file['id'])[0] ?? 'Sheet1')."'";
            }
            $response = $this->get($account, 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($file['id']).'/values/'.rawurlencode($range), ['valueRenderOption' => 'FORMATTED_VALUE', 'majorDimension' => 'ROWS']);
            if (! $response->successful()) {
                $this->fail($response);
            }

            return $this->clean($response->json('values') ?? []);
        }
        if ($mime === self::DOC) {
            $response = $this->get($account, self::API.'/files/'.rawurlencode($file['id']).'/export', ['mimeType' => 'text/html']);
            if (! $response->successful()) {
                $this->fail($response);
            }

            return $this->clean($this->docTable($response->body()));
        }
        $response = $this->get($account, self::API.'/files/'.rawurlencode($file['id']), ['alt' => 'media', 'supportsAllDrives' => 'true']);
        if (! $response->successful()) {
            $this->fail($response);
        }
        if (str_contains($mime, 'spreadsheetml') || $mime === 'application/vnd.ms-excel') {
            return $this->clean($this->excel($response->body(), $mime));
        }

        return $this->clean($this->csv($response->body(), $mime === 'text/tab-separated-values' ? "\t" : null));
    }

    /** CSV text into rows. Detects comma, semicolon or tab, and strips a UTF-8 byte order mark. */
    public function csv(string $body, ?string $delimiter = null): array
    {
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body);
        if (! mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }
        if ($delimiter === null) {
            $first = strtok($body, "\n") ?: '';
            $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
            arsort($counts);
            $delimiter = array_key_first($counts);
        }
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $body);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false && count($rows) <= self::MAX_ROWS) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    protected function excel(string $body, string $mime): array
    {
        $path = tempnam(sys_get_temp_dir(), 'drive');
        file_put_contents($path, $body);
        try {
            $reader = IOFactory::createReader(str_contains($mime, 'spreadsheetml') ? 'Xlsx' : 'Xls');
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getSheet(0);
            $rows = [];
            foreach ($sheet->getRowIterator() as $i => $row) {
                if ($i > self::MAX_ROWS + 1) {
                    break;
                }
                $cells = [];
                foreach ($row->getCellIterator() as $cell) {
                    $cells[] = (string) $cell->getFormattedValue();
                }
                $rows[] = $cells;
            }

            return $rows;
        } catch (\Throwable $exception) {
            throw new IntegrationException('This Excel file could not be read. Open it in Google Sheets and pick the Sheet instead.');
        } finally {
            @unlink($path);
        }
    }

    /** The first table in a Google Doc, exported as HTML. */
    protected function docTable(string $html): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
        $table = $dom->getElementsByTagName('table')->item(0);
        if (! $table) {
            throw new IntegrationException('This Google Doc has no table. Put the list in a table (one row per person, with a header row), or use a Google Sheet.');
        }
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $td) {
                if (in_array($td->nodeName, ['td', 'th'], true)) {
                    $cells[] = trim(preg_replace('/\s+/u', ' ', $td->textContent));
                }
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    /** Trim cells, drop blank rows, and cap the row count. */
    protected function clean(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $row = array_map(fn ($cell) => trim((string) $cell), (array) $row);
            if (implode('', $row) === '') {
                continue;
            }
            $out[] = $row;
            if (count($out) > self::MAX_ROWS) {
                break;
            }
        }

        return $out;
    }

    protected function present(array $f): array
    {
        $mime = (string) ($f['mimeType'] ?? '');

        return [
            'id' => (string) $f['id'], 'name' => (string) ($f['name'] ?? 'Untitled'), 'mime' => $mime,
            'kind' => $mime === self::FOLDER ? 'folder' : (isset(self::LISTS[$mime]) ? 'list' : 'other'),
            'type' => $mime === self::FOLDER ? 'Folder' : (self::LISTS[$mime] ?? 'File'),
            'modified' => $f['modifiedTime'] ?? null, 'version' => isset($f['version']) ? (string) $f['version'] : ($f['modifiedTime'] ?? null),
            'link' => $f['webViewLink'] ?? null, 'owner' => $f['owners'][0]['displayName'] ?? null,
        ];
    }

    protected function quote(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }
}
