<?php
// Small display helpers; no framework or dependencies.
function escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Filters operate on individual offers first. Link to the lowest matching rate.
function property_cards(array $offers): array {
    $cards = [];
    foreach ($offers as $offer) {
        $id = $offer['property_id'];
        if (!isset($cards[$id]) || $offer['monthly_rent'] < $cards[$id]['monthly_rent']) {
            $cards[$id] = $offer;
        }
    }
    return array_values($cards);
}

function property_summary(array $home): string {
    $parts = [];
    if (isset($home['usc_distance_meters'])) {
        $parts[] = number_format($home['usc_distance_meters'] / 1609.344, 1) . ' mi to USC';
    }
    if (!empty($home['last_seen_at'])) {
        $parts[] = 'Checked ' . date('M j, Y', strtotime($home['last_seen_at']));
    }
    return implode(' · ', $parts);
}

function original_url(array $home): string {
    $url = $home['listing_url'] ?? '';
    return filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https' ? $url : '';
}

function rent_label(array $home): string {
    $rent = (float)$home['monthly_rent'];
    return '$' . number_format($rent, fmod($rent, 1.0) ? 2 : 0) . '/mo ' . strtolower($home['rent_basis']);
}

function listing_dates(array $home): string {
    $dates = [];
    if (!empty($home['available_from'])) {
        $date = $home['available_from'];
        $dates[] = $date <= date('Y-m-d') ? 'Available now' : 'Available ' . date('M j, Y', strtotime($date));
    }
    if (!empty($home['last_seen_at'])) {
        $dates[] = 'Checked ' . date('M j, Y', strtotime($home['last_seen_at']));
    }
    return implode(' · ', $dates);
}

function home_specs(array $home) {
    $type = strtolower((string) ($home['unit_type'] ?? ''));
    $parts = [];
    if (in_array($type, ['private bedroom', 'shared bedroom', 'bed space'], true)) {
        $parts[] = ucfirst($type);
        $parts[] = (float)$home['bedrooms'] . ' bed / ' . (float)$home['bathrooms'] . ' bath home';
    } elseif (strpos($type, 'private room') !== false) {
        $parts[] = 'Private room';
    } elseif (strpos($type, 'studio') !== false ||
              (isset($home['bedrooms']) && (float) $home['bedrooms'] === 0.0)) {
        $parts[] = 'Studio';
    } else {
        if (isset($home['bedrooms'])) { $parts[] = (float) $home['bedrooms'] . ((float) $home['bedrooms'] === 1.0 ? ' bedroom in home' : ' bedrooms in home'); }
        if (isset($home['bathrooms'])) { $parts[] = (float) $home['bathrooms'] . ((float) $home['bathrooms'] === 1.0 ? ' bathroom' : ' bathrooms'); }
    }
    return implode(' · ', $parts);
}

function photo_source($url) {
    if (!is_string($url) || trim($url) === '') { return ''; }
    $url = trim($url);
    if (filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https') {
        if (in_array(parse_url($url, PHP_URL_HOST), ['example.com', 'www.example.com'], true)) { return ''; }
        return $url;
    }
    if (preg_match('~\A(?!/)(?!.*\.\.)[a-zA-Z0-9_./-]+\z~', $url)) {
        return $url;
    }
    return '';
}

function request_text(array $input, $key, $default = '') {
    return isset($input[$key]) && is_string($input[$key])
        ? substr(trim($input[$key]), 0, 160) : $default;
}

