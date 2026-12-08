<?php
// Offline operator tool. Never accept requests, config or input from the web.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('America/Los_Angeles');
umask(0077);
function check($ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
check(in_array($argv[1] ?? '', ['check','publish'], true) && $argc === 5,
    'Usage: php import.php check|publish batch.json config.php|--append-homesc|--add-photos private-backup-directory');
$batch = json_decode(file_get_contents($argv[2]), true, 32, JSON_THROW_ON_ERROR);
check($batch['checked'] === date('Y-m-d') && empty($batch['rejected']['page errors']), 'Use a complete same-day collection');
$keys = [];
foreach ($batch['properties'] as $b) {
    $a = deg2rad($b['lat']); $c = deg2rad(34.0224);
    $distance = 12742000 * asin(sqrt(sin(($a-$c)/2)**2 + cos($a)*cos($c)*sin(deg2rad($b['lng']+118.2851)/2)**2));
    check($distance <= 3218.688 && round($distance) == $b['meters'] && $b['name'] && $b['street']
        && preg_match('/^900[0-9]{2}$/D',$b['zip']) && $b['rows'] && count(array_unique($b['photos'])) >= 2
        && preg_match('~^https://www\.moohousing\.com/properties/[a-z0-9-]+$~D',$b['url']), 'Invalid property');
    foreach ($b['photos'] as $photo) {
        check(str_starts_with($photo,'https://images.ctfassets.net/') && strlen($photo)<=500, 'Invalid photo');
    }
    foreach ($b['rows'] as $r) {
        check($r['key'] && !isset($keys[$r['key']]) && $r['label'] && $r['beds']>0 && $r['baths']>0
            && in_array($r['basis'],['Per Unit','Per Bedroom'],true) && $r['rent']>0 && $r['available'] && date('Y-m-d',strtotime($r['available']))===$r['available'], 'Invalid or duplicate offer');
        $keys[$r['key']] = true;
    }
}
$photosOnly = $argv[3] === '--add-photos';
$append = $photosOnly || $argv[3] === '--append-homesc';
check(count($keys)===$batch['selected'] && count($keys)>=($append ? 1 : 50) && ($photosOnly || count($keys)<=100), 'Invalid batch size');
if ($append) {
    require_once __DIR__ . '/../browse_data.php';
    $db = browse_database();
    check($db->query('SELECT DATABASE()')->fetch_row()[0] === 'graden_housing', 'Unexpected target database');
} else {
    $config = require $argv[3];
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['host'],$config['user'],$config['password'],$config['database'],(int)$config['port']);
    $db->set_charset('utf8mb4');
}
function sql(string $query, array $values=[]): array {
    global $db;
    static $cache = [];
    $stmt = $cache[$query] ??= $db->prepare($query);
    $stmt->execute($values);
    return $stmt->field_count ? $stmt->get_result()->fetch_all(MYSQLI_ASSOC) : [];
}
function insertRow(string $query, array $values=[]): int {
    global $db;
    sql($query,$values);
    return $db->insert_id;
}
function lookup(string $table, string $id): array {
    return array_column(sql("SELECT $id,name FROM $table"),$id,'name');
}
check(is_dir($argv[4]) || mkdir($argv[4],0700,true),'Cannot create private backup folder');
check(sql("SELECT GET_LOCK('homesc_moo_import',2) locked")[0]['locked']==1,'Another import is running');
$db->begin_transaction();
try {
    $backup=[];
    foreach (['properties','listings','units','photos','data_sources','property_managers','housing_amenities','price_history','neighborhoods'] as $table) {
        $backup[$table]=sql("SELECT * FROM $table FOR UPDATE");
    }
    $file=$argv[4].'/housing-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
    $json=json_encode($backup,JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    check(file_put_contents($file,$json)===strlen($json) && file_get_contents($file)===$json,'Backup failed');
    echo "Backup $file\n";
    $source=lookup('data_sources','source_id')['Moo Housing'] ?? null;
    $base='https://www.moohousing.com';
    check(!$append || $source, 'Append requires an existing Moo Housing import');
    if (!$source) {
        $ids=array_map('intval',array_column($backup['listings'],'listing_id')); sort($ids);
        $pids=array_map('intval',array_column($backup['properties'],'property_id')); sort($pids);
        check($ids===range(1,28) && $pids===range(1,19),'Legacy inventory changed. Review before cutover.');
        $source=insertRow("INSERT INTO data_sources (name,source_type,base_url,license_type,last_checked_at)
            VALUES ('Moo Housing','Property manager',?,'Provider-hosted links, ACAD 276 attribution',NOW())",[$base]);
        sql("UPDATE listings SET status='inactive' WHERE listing_id BETWEEN 1 AND 28");
        sql("UPDATE properties SET status='pending' WHERE property_id BETWEEN 1 AND 19");
    }
    $manager=lookup('property_managers','manager_id')['Moo Housing'] ??
        insertRow("INSERT INTO property_managers (name,manager_type,website_url) VALUES ('Moo Housing','Property manager',?)",[$base]);
    $propertyTypes=lookup('property_types','property_type_id');
    $affiliation=lookup('affiliation_types','affiliation_type_id')['Independent'];
    $types=lookup('unit_types','unit_type_id');
    $bases=lookup('rent_bases','rent_basis_id');
    $amenities=lookup('amenities','amenity_id');
    $existing=array_column(sql('SELECT * FROM listings WHERE source_id=?',[$source]),null,'external_listing_id');
    $neighborhoods=lookup('neighborhoods','neighborhood_id');
    $added=0;
    $photoCount=0;
    foreach ($batch['properties'] as $b) {
        $pid=sql('SELECT property_id FROM properties WHERE source_id=? AND street_address=?',[$source,$b['street']])[0]['property_id'] ?? null;
        if ($photosOnly) {
            check($pid && sql('SELECT listing_id FROM listings WHERE property_id=? AND source_id=? AND listing_url=? LIMIT 1',[$pid,$source,$b['url']]), 'Property source mismatch');
            $urls = array_column(sql('SELECT file_url FROM photos WHERE property_id=?',[$pid]),'file_url');
            foreach (array_diff(array_unique($b['photos']),$urls) as $photo) {
                sql('INSERT INTO photos (property_id,source_id,file_url,caption) VALUES (?,?,?,?)',
                    [$pid,$source,$photo,$b['name'].' | Property photo by Moo Housing']);
                $photoCount++;
            }
            continue;
        }
        if (!$pid) {
            $propertyType=$propertyTypes[in_array('Per Bedroom',array_column($b['rows'],'basis'),true) ? 'Co-Living' : 'Student Housing'];
            $area=match($b['zip']) {
                '90037'=>'South of Campus', '90018'=>'West of Campus',
                default => $b['lat']>34.025 ? 'North of Campus' : 'West of Campus'
            };
            $neighborhoods[$area] ??= insertRow('INSERT INTO neighborhoods (name) VALUES (?)',[$area]);
            $desc='Off-campus housing managed by Moo Housing at '.$b['street'].', Los Angeles. ';
            if ($b['amenities']) { $desc.='The manager lists these features for the property: '.implode(', ',$b['amenities']).'. '; }
            $desc.='Match the offer above to the floor plan on the original listing. Bedroom and bathroom counts cover the whole home.';
            $pid=insertRow("INSERT INTO properties (name,property_type_id,neighborhood_id,manager_id,affiliation_type_id,source_id,
                street_address,city,state,zip_code,latitude,longitude,description,usc_distance_meters,status)
                VALUES (?,?,?,?,?,?,?,'Los Angeles','CA',?,?,?,?,?,'published')",
                [$b['name'],$propertyType,$neighborhoods[$area],$manager,$affiliation,$source,$b['street'],$b['zip'],$b['lat'],$b['lng'],$desc,$b['meters']]);
            foreach ($b['photos'] as $photo) {
                sql('INSERT INTO photos (property_id,source_id,file_url,caption) VALUES (?,?,?,?)',
                    [$pid,$source,$photo,$b['name'].' | Property photo by Moo Housing']);
            }
        }
        foreach ($b['rows'] as $r) {
            // Additive reruns protect edits and leased statuses maintained by admins.
            if (isset($existing[$r['key']])) { continue; }
            $basis=$bases[$r['basis']];
            $unitType=$types['Private Bedroom'];
            if ($r['basis']==='Per Unit') {
                $unitType=$types[match((int)$r['beds']) {
                    1=>'One Bedroom', 2=>'Two Bedroom', 3=>'Three Bedroom', 4=>'Four Bedroom', default=>'Five Plus Bedrooms'
                }];
            }
            $uid=insertRow('INSERT INTO units (property_id,unit_type_id,unit_label,bedrooms,bathrooms,square_feet,furnished) VALUES (?,?,?,?,?,?,?)',
                [$pid,$unitType,$r['label'],$r['beds'],$r['baths'],$r['sqft'],in_array('Furnished',$b['amenities'])?1:null]);
            foreach ($b['amenities'] as $name) {
                sql('INSERT INTO housing_amenities (unit_id,amenity_id,is_available,last_verified_at) VALUES (?,?,1,NOW())',[$uid,$amenities[$name]]);
            }
            $lid=insertRow("INSERT INTO listings (property_id,unit_id,source_id,external_listing_id,title,monthly_rent,rent_basis_id,
                available_from,listing_url,status,last_seen_at) VALUES (?,?,?,?,?,?,?,?,?,'active',NOW())",
                [$pid,$uid,$source,$r['key'],$r['label'],$r['rent'],$basis,$r['available'],$b['url']]);
            if (!empty($b['fees'])) {
                sql('UPDATE listings SET application_fee=45, lease_length_months=12, security_deposit=monthly_rent WHERE listing_id=?',[$lid]);
            }
            sql('INSERT INTO price_history (listing_id,monthly_rent,observed_at) VALUES (?,?,NOW())',[$lid,$r['rent']]);
            $added++;
        }
    }
    if (!$photosOnly) { sql('UPDATE data_sources SET last_checked_at=NOW() WHERE source_id=?',[$source]); }
    $visible=sql("SELECT h.*,l.external_listing_id,l.listing_url,p.latitude,p.longitude,
        (SELECT COUNT(DISTINCT file_url) FROM photos WHERE property_id=p.property_id AND review_id IS NULL AND unit_id IS NULL) photo_count
        FROM vw_housing_overview h JOIN listings l USING(listing_id) JOIN properties p ON p.property_id=h.property_id
        WHERE l.source_id=? AND l.status='active' AND (l.available_until IS NULL OR l.available_until>=CURDATE())",[$source]);
    $byKey=array_column($visible,null,'external_listing_id');
    check(count($visible)===count($byKey),'Duplicate public IDs');
    foreach ($batch['properties'] as $b) {
        foreach ($b['rows'] as $r) {
            if (isset($existing[$r['key']])) { continue; }
            $v=$byKey[$r['key']] ?? null;
            check($v && $v['monthly_rent']==$r['rent'] && $v['rent_basis']===$r['basis'] && $v['available_from']===$r['available']
                && $v['bedrooms']==$r['beds'] && $v['bathrooms']==$r['baths'] && $v['photo_count']>=2
                && $v['latitude']==$b['lat'] && $v['longitude']==$b['lng'] && $v['listing_url']===$b['url'], 'Public view mismatch');
        }
    }
    check(!sql('SELECT listing_id FROM vw_housing_overview WHERE listing_id<=28'),'Legacy inventory visible');
    echo "Added photos $photoCount, new offers $added, visible ".count($visible)."\n";
    if ($argv[1]==='publish') { $db->commit(); echo "Committed\n"; }
    else { $db->rollback(); echo "Check rolled back\n"; }
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
