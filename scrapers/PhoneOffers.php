<?php
require_once __DIR__ . '/BaseScraper.php';

final class PhoneOffers extends BaseScraper {
    public static function variant($title) {
        if (preg_match('/^(.+?)\s+(?:5G\s+)?(?:AI\s+)?Smartphone\b.*?\b(\d+)\s*(GB|TB)\s+Storage\b/i', $title, $spec)) {
            $query = trim($spec[1]) . ' ' . $spec[2] . strtoupper($spec[3]);
            preg_match('/\(([a-z ]+),\s*(\d+)\s*GB RAM/i', $title, $variant);
            return [$query, trim($variant[1] ?? ''), $variant[2] ?? ''];
        }
        if (preg_match('/^(.+?)\s+5G\s*\(([^,]+),\s*(\d+)\s*(GB|TB)\)\s*\((\d+)\s*GB RAM\)/i', $title, $m)) {
            return [trim($m[1]).' '.$m[3].strtoupper($m[4]), trim($m[2]), $m[5]];
        }
        return [$title, '', ''];
    }

    public static function jobs($query, $color, $ram) {
        if (!$color || !$ram || !preg_match('/^(.+?)\s+(\d+)(GB|TB)$/i', $query, $m)) return [];
        $slug = static fn($s) => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
        $model = $slug($m[1]);
        $shade = $slug($color);
        $size = $m[2];
        $unit = strtolower($m[3]);
        if (!$model || !$shade || !ctype_digit((string)$ram)) return [];
        $paths = [
            'Snapmint' => "https://snapmint.com/p/$model-5g-$shade-$size-$unit-$ram-gb-ram-new-launches-on-emi",
            'The Chennai Mobiles' => "https://www.thechennaimobiles.com/$model-5g-ai-smartphone-$shade-{$ram}gb-$size$unit",
            'myG' => 'https://www.myg.in/mobile-phones/' . explode('-', $model)[0] . "/$model-5g-ai-{$ram}gb-$size$unit-$shade/",
        ];
        $jobs = [];
        foreach ($paths as $store => $url) {
            $jobs[strtolower($store)] = fn() => (new self())->scrape($url);
        }
        return $jobs;
    }

    public static function matches($query, $color, $ram, $title) {
        $normalize = static function ($s) {
            $s = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($s)));
            return preg_replace('/(\d) (gb|tb)\b/', '$1$2', $s);
        };
        $required = explode(' ', $normalize("$query $color"));
        $actual = explode(' ', $normalize($title));
        if (array_diff($required, $actual)) return false;
        $extra = array_diff($actual, $required);
        if (array_intersect(['case','cover','protector','refurbished','renewed','dummy','compatible','plus','pro','ultra','max','fe','lite'], $extra)) return false;
        if ($ram && !in_array($ram.'gb', $actual, true)) return false;
        return true;
    }

    public function scrape($url) {
        $page = $this->fetchHTML($url);
        if (!$page || rtrim($page['finalUrl'], '/') !== rtrim($url, '/')) return [];
        $xpath = $this->createXPath($page['html']);
        if (!$xpath) return [];
        $props = json_decode($xpath->evaluate('string(//script[@id="__NEXT_DATA__"])'), true)['props']['pageProps'] ?? [];
        switch (parse_url($url, PHP_URL_HOST)) {
            case 'snapmint.com':
                $item = $props['productDetails'] ?? [];
                if (($item['slug'] ?? '') !== basename($url) || !empty($item['soldOut'])) return [];
                $platform = 'Snapmint';
                $name = $item['name'] ?? '';
                $price = $item['sellingPrice'] ?? 0;
                break;
            case 'www.thechennaimobiles.com':
                $item = $props['prodDetails']['appData'][0] ?? [];
                if (($item['SEO_title'] ?? '') !== basename($url) || ($item['stock_count'] ?? 0) < 1
                    || ($item['product_status'] ?? '') !== 'active') return [];
                $platform = 'The Chennai Mobiles';
                $name = $item['product_name'] ?? '';
                $price = ($item['discount_price'] ?? 0) ?: ($item['product_price'] ?? 0);
                break;
            case 'www.myg.in':
                foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
                    $item = json_decode($script->textContent, true);
                    if (basename($item['@type'] ?? '') !== 'Product') continue;
                    $offer = $item['offers'][0] ?? $item['offers'] ?? [];
                    if (basename($offer['availability'] ?? '') !== 'InStock' || ($offer['priceCurrency'] ?? '') !== 'INR') continue;
                    $platform = 'myG';
                    $name = $item['name'] ?? '';
                    $price = $offer['price'] ?? 0;
                    break;
                }
                break;
            default: return [];
        }
        if (empty($name) || !is_numeric($price ?? null) || $price <= 0) return [];
        return [['platform'=>$platform, 'productName'=>$name, 'price'=>(float)$price,
            'currency'=>'INR', 'link'=>$url, 'availability'=>$platform === 'Snapmint' ? 'Check seller availability' : 'In Stock']];
    }
}
