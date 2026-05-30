<?php
defined('_JEXEC') or die;

class WebDavClient
{
    private string $baseUrl;
    private string $username;
    private string $password;

    public function __construct(array $config)
    {
        $this->baseUrl = rtrim((string)($config['base_url'] ?? ''), '/');
        $this->username = (string)($config['username'] ?? '');
        $this->password = (string)($config['password'] ?? '');
        if ($this->baseUrl === '' || $this->username === '' || $this->password === '') throw new RuntimeException('WebDAV URL, username and password are required.');
    }

    private function request(string $method, string $path, array $options = []): array
    {
        $ch = curl_init($this->baseUrl . '/' . ltrim($path, '/'));
        if (!$ch) throw new RuntimeException('Unable to initialize cURL.');
        $default = [CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_USERPWD=>$this->username.':'.$this->password,CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_TIMEOUT=>120];
        foreach ($options as $key => $value) $default[$key] = $value;
        curl_setopt_array($ch, $default);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($errno) throw new RuntimeException('cURL error: ' . $error);
        return ['status'=>$status,'body'=>(string)$body];
    }

    public function mkcol(string $dir): void
    {
        $r = $this->request('MKCOL', trim($dir, '/'), [CURLOPT_TIMEOUT=>60]);
        if (!in_array($r['status'], [200,201,204,301,302,405], true)) throw new RuntimeException('Unable to create remote folder. HTTP ' . $r['status']);
    }

    public function upload(string $localFile, string $remoteFile): void
    {
        $fh = fopen($localFile, 'rb');
        if (!$fh) throw new RuntimeException('Unable to open local file for upload.');
        $r = $this->request('PUT', $remoteFile, [CURLOPT_PUT=>true,CURLOPT_INFILE=>$fh,CURLOPT_INFILESIZE=>filesize($localFile),CURLOPT_TIMEOUT=>3600]);
        fclose($fh);
        if (!in_array($r['status'], [200,201,204], true)) throw new RuntimeException('WebDAV upload failed. HTTP ' . $r['status']);
    }

    public function delete(string $remoteFile): void
    {
        $r = $this->request('DELETE', $remoteFile, [CURLOPT_TIMEOUT=>60]);
        if (!in_array($r['status'], [200,202,204,404], true)) throw new RuntimeException('WebDAV delete failed. HTTP ' . $r['status']);
    }

    public function listZipFiles(string $dir): array
    {
        $xml = '<?xml version="1.0" encoding="utf-8" ?><d:propfind xmlns:d="DAV:"><d:prop><d:getlastmodified/><d:getcontentlength/><d:resourcetype/></d:prop></d:propfind>';
        $r = $this->request('PROPFIND', rtrim($dir, '/') . '/', [CURLOPT_HTTPHEADER=>['Depth: 1','Content-Type: application/xml'],CURLOPT_POSTFIELDS=>$xml,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>120]);
        if ($r['status'] !== 207) throw new RuntimeException('WebDAV list failed. HTTP ' . $r['status']);
        $files = [];
        if (preg_match_all('/<[^:>]*:?href>(.*?)<\/[^:>]*:?href>/i', $r['body'], $matches)) {
            foreach ($matches[1] as $href) {
                $name = basename(parse_url(html_entity_decode($href, ENT_QUOTES | ENT_XML1), PHP_URL_PATH) ?: '');
                if ($name !== '' && str_ends_with($name, '.zip')) $files[] = $name;
            }
        }
        return array_values(array_unique($files));
    }
}
