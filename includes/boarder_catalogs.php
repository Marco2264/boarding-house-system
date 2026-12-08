<?php
// Only fixed catalog URLs are fetched; saved names/contacts/birthdays never leave the app.
function catalogJson(string $url): array {
    $directory = __DIR__.'/../config/catalog-cache';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) throw new RuntimeException('Unable to prepare address and occupation lists.');
    $path = $directory.'/'.hash('sha256', $url).'.json';
    $cached = is_file($path) ? json_decode(file_get_contents($path), true) : null;
    if (is_array($cached) && filemtime($path) > time()-86400) return $cached;
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>12, CURLOPT_HTTPHEADER=>['Accept: application/json'], CURLOPT_USERAGENT=>'BoardingHouseSystem/1.0']);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $data = is_string($body) ? json_decode($body, true) : null;
    if ($status === 200 && is_array($data)) {
        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $data;
    }
    if (is_array($cached)) return $cached;
    throw new RuntimeException('The address or occupation service is unavailable. Please retry shortly.');
}
function addressChoices(string $kind, string $parent=''): array {
    if ($kind === 'provinces') {
        $rows = catalogJson('https://psgc.gitlab.io/api/provinces/');
        $rows[] = ['code'=>'130000000', 'name'=>'Metro Manila (NCR)'];
    } else {
        if (!preg_match('/^[0-9]{9}$/D', $parent)) throw new RuntimeException('Choose a valid parent address.');
        if ($kind === 'cities') {
            $path = $parent === '130000000' ? 'regions/'.$parent : 'provinces/'.$parent;
            $rows = catalogJson('https://psgc.gitlab.io/api/'.$path.'/cities-municipalities/');
        } elseif ($kind === 'barangays') {
            $rows = catalogJson('https://psgc.gitlab.io/api/cities-municipalities/'.$parent.'/barangays/');
        } else throw new RuntimeException('Invalid address list.');
    }
    $result = [];
    foreach ($rows as $row) if (isset($row['code'], $row['name'])) $result[] = ['code'=>$row['code'], 'name'=>$row['name']];
    usort($result, fn($a,$b)=>strnatcasecmp($a['name'], $b['name']));
    return $result;
}
function selectedAddress(array $choices, string $code): string {
    foreach ($choices as $choice) if ($choice['code'] === $code) return $choice['name'];
    throw new RuntimeException('Choose an address from the list. Province, city and barangay must match.');
}
function occupationChoices(string $query): array {
    if (strlen($query)>100) throw new RuntimeException('Occupation search is too long.');
    $data = catalogJson('https://ec.europa.eu/esco/api/search?'.http_build_query(['type'=>'occupation','language'=>'en','text'=>$query,'limit'=>30]));
    $result = [];
    foreach ($data['_embedded']['results'] ?? [] as $row) {
        if (isset($row['uri'], $row['title'])) $result[] = ['code'=>$row['uri'], 'name'=>$row['title']];
    }
    return $result;
}
function occupationName(string $uri): string {
    if (!preg_match('~^http://data\.europa\.eu/esco/occupation/[a-f0-9-]{36}$~D', $uri)) throw new RuntimeException('Choose an occupation from the list.');
    $data = catalogJson('https://ec.europa.eu/esco/api/resource/occupation?'.http_build_query(['uri'=>$uri, 'language'=>'en']));
    $name = $data['preferredLabel']['en'] ?? $data['title'] ?? null;
    if (!is_string($name) || $name==='') throw new RuntimeException('Choose a valid occupation.');
    return $name;
}
function boarderAge(?string $birthday): ?int {
    return $birthday ? (new DateTimeImmutable($birthday))->diff(new DateTimeImmutable('today'))->y : null;
}
