<?php
function portablePrices(string $url): array {
    $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
    $sources = [
        'amazon.in'=>'Amazon', 'amazon.com'=>'Amazon', 'amzn.in'=>'Amazon',
        'amzn.to'=>'Amazon', 'flipkart.com'=>'Flipkart', 'myntra.com'=>'Myntra',
        'snapdeal.com'=>'Snapdeal', 'iplanet.one'=>'iPlanet'
    ];
    foreach ($sources as $domain=>$store) {
        if ($host !== $domain && !str_ends_with($host, '.'.$domain)) continue;
        $class = $store.'Scraper';
        require_once __DIR__.'/../scrapers/'.$class.'.php';
        $offer = (new $class())->scrape($url);
        if (empty($offer['success']) || ($offer['price'] ?? 0) <= 0) return [];
        return ['success'=>true, 'prices'=>[$offer]];
    }
    return [];
}
