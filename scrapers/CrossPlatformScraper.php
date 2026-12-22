<?php
// scrapers/CrossPlatformScraper.php
// Searches Flipkart and Snapdeal for a given product name and returns price entries.
// Used by fetch_product.php after the primary platform scraper runs.
require_once __DIR__ . '/BaseScraper.php';
require_once __DIR__ . '/VijaySalesScraper.php';
require_once __DIR__ . '/RelianceDigitalScraper.php';
require_once __DIR__ . '/PoorvikaScraper.php';
require_once __DIR__ . '/iPlanetScraper.php';
require_once __DIR__ . '/CromaScraper.php';

class CrossPlatformScraper extends BaseScraper {

    // We never use this directly, but BaseScraper needs it.
    public function scrape($url) { return ['success' => false]; }

    // ------------------------------------------------------------------
    // Public entry point
    // $skipPlatform: platform already scraped by the primary scraper
    // ------------------------------------------------------------------
    public function searchAll($productName, $skipPlatform = '', $includeAggregators = true, $color = '', $ram = '') {
        require_once __DIR__ . '/PhoneOffers.php';
        require_once __DIR__ . '/PriceAggregatorScraper.php';
        [$productName, $parsedColor, $parsedRam] = PhoneOffers::variant($productName);
        $color = $color ?: $parsedColor;
        $ram = $ram ?: $parsedRam;
        $query = $this->simplifyName($productName);
        if (preg_match('/\b\d+(GB|TB)$/i', $productName)) $query = $productName;
        $jobs = [
            'flipkart' => fn() => array_filter([$this->searchFlipkart($query, $color, $ram)]),
            'amazon' => fn() => array_filter([$this->searchAmazon($query, $color, $ram)]),
            'snapdeal' => fn() => array_filter([$this->searchSnapdeal($query)]),
            'vijay sales' => fn() => (new VijaySalesScraper())->search($query),
            'reliance digital' => fn() => (new RelianceDigitalScraper())->search($query),
            'poorvika' => fn() => (new PoorvikaScraper())->search($query),
            'croma' => fn() => (new CromaScraper())->search($query),
        ];
        if (preg_match('/apple|iphone|ipad|macbook|airpods/i', $query)) {
            $jobs['iplanet'] = fn() => (new iPlanetScraper())->search($query);
        }
        if ($includeAggregators) {
            $jobs += (new PriceAggregatorScraper())->jobsFor($query, $skipPlatform);
        }
        $jobs += PhoneOffers::jobs($query, $color, $ram);
        unset($jobs[strtolower($skipPlatform)]);
        $results = [];
        foreach (self::parallelSearch($jobs) as $offer) {
            $link = $offer['link'] ?? '';
            $store = strtolower(trim($offer['platform'] ?? ''));
            if (!$store || $store === strtolower($skipPlatform) || ($offer['price'] ?? 0) < 10
                || !filter_var($link, FILTER_VALIDATE_URL) || parse_url($link, PHP_URL_SCHEME) !== 'https'
                || preg_match('~/(search|s|searchB)(?:/|[?]|$)~i', $link)
                || preg_match('/out.of.stock|unavailable|sold.out/i', $offer['availability'] ?? '')) continue;
            $title = $offer['productName'] ?? $offer['name'] ?? rawurldecode(parse_url($link, PHP_URL_PATH) ?? '');
            if (!PhoneOffers::matches($query, $color, $ram, $title)) continue;
            if (!isset($results[$store]) || $results[$store]['price'] > $offer['price']) $results[$store] = $offer;
        }
        error_log('[CrossPlatform] Matched stores: ' . implode(', ', array_keys($results)));
        $results = array_values($results);
        usort($results, fn($a,$b) => $a['price'] <=> $b['price']);
        return $results;
    }

    // ------------------------------------------------------------------
    // Flipkart search
    // ------------------------------------------------------------------
    private function searchFlipkart($query, $color, $ram = '', $specific = false) {
        $term = $specific ? "$query $color" : $query;
        $url = 'https://www.flipkart.com/search?sort=popularity&q=' . rawurlencode($term);
        $r   = $this->fetchHTML($url, 'https://www.google.com/search?q=' . rawurlencode("flipkart $query"));
        if (!$r) return null;

        $html  = $r['html'];
        $xpath = $this->createXPath($html);
        $price = 0.0;
        $link  = $url;
        $title = '';

        // Match the price and URL within one product card, never across variants.
        if ($xpath && preg_match('/\b\d+(?:GB|TB)$/i', $query)) {
            $normalize = static function ($value) {
                $words = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($value)));
                return preg_replace('/(\d) (gb|tb)\b/', '$1$2', $words);
            };
            $required = explode(' ', $normalize($query . ' ' . $color));
            foreach ($xpath->query('//a[contains(@href,"/p/")]') as $card) {
                $href = $card->getAttribute('href');
                if (!preg_match('~^/([^/?]+)/p/(itm[a-z0-9]+)\?[^#]*?\bpid=([a-z0-9]+)(?:&|$)~i', $href, $parts)) continue;
                $tokens = explode(' ', $normalize($parts[1]));
                if (array_diff($required, $tokens)) continue;
                if (array_intersect(['plus','pro','ultra','max','fe','lite'], array_diff($tokens, $required))) continue;
                if (!preg_match('/₹\s*([\d,]+(?:\.\d+)?)/u', $card->textContent, $amount)) continue;
                $value = (float)str_replace(',', '', $amount[1]);
                if ($value < 10) continue;
                $name = $parts[1];
                if (preg_match('/(\d+)\s*GB\s+RAM/i', $card->textContent, $memory)) $name .= ' '.$memory[1].'GB RAM';
                if (!PhoneOffers::matches($query, $color, $ram, $name)) continue;
                return [
                    'productName' => $name,
                    'platform' => 'Flipkart', 'price' => $value, 'currency' => 'INR',
                    'link' => "https://www.flipkart.com/{$parts[1]}/p/{$parts[2]}?pid={$parts[3]}",
                ];
            }
            return !$specific && $color ? $this->searchFlipkart($query, $color, $ram, true) : null;
        }

        // JSON-LD on search page (sometimes present for first result)
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $lms)) {
            foreach ($lms[1] as $lm) {
                $d = @json_decode(trim($lm), true);
                if (is_array($d)) {
                    $items = ($d['@type'] ?? '') === 'ItemList' ? ($d['itemListElement'] ?? []) : [$d];
                    foreach ($items as $item) {
                        $p = isset($item['item']) ? $item['item'] : $item;
                        if (isset($p['offers']['price'])) {
                            $price = floatval($p['offers']['price']);
                            $title = $p['name']  ?? '';
                            $link  = $p['offers']['url'] ?? ($p['url'] ?? $url);
                            break 2;
                        }
                    }
                }
            }
        }

        // XPath: product price in search list
        if ($price <= 0) {
            $priceText = $this->xpathFirst($xpath, [
                "//div[contains(@class,'_30jeq3') and contains(@class,'_16Jk6d')]",
                "//div[contains(@class,'Nx9bqj')]",
                "//div[contains(@class,'_30jeq3')]",
                "//div[contains(@class,'_1vC4OE')]",
            ]);
            $price = $this->cleanPrice($priceText);
        }

        // Product title
        if (empty($title)) {
            $title = $this->cleanText($this->xpathFirst($xpath, [
                "//div[contains(@class,'_4rR01T')]",
                "//a[contains(@class,'s1Q9rs')]",
                "//a[contains(@class,'KzDlHZ')]",
                "//a[contains(@class,'WKTcLC')]",
            ]));
        }

        // Product link
        if ($link === $url) {
            $hrefText = $this->xpathAttr($xpath, [
                "//a[contains(@class,'s1Q9rs')]/@href",
                "//a[contains(@class,'KzDlHZ')]/@href",
                "//a[contains(@class,'WKTcLC')]/@href",
            ]);
            if (!empty($hrefText)) {
                $link = (strpos($hrefText, 'http') === 0) ? $hrefText : 'https://www.flipkart.com' . $hrefText;
            }
        }

        // Regex fallback
        if ($price < 10 && preg_match('/"finalPrice"\s*:\s*([\d]+)/i', $html, $m)) {
            $price = floatval($m[1]);
        }

        // Reject obviously bogus prices (min ₹10)
        if ($price < 10) return null;
        error_log("[CrossPlatform/Flipkart] price=$price title=" . substr($title, 0, 40));
        return [
            'platform'     => 'Flipkart',
            'price'        => $price,
            'currency'     => 'INR',
            'availability' => 'In Stock',
            'link'         => $link,
        ];
    }

    // ------------------------------------------------------------------
    // Amazon India search
    // ------------------------------------------------------------------
    private function searchAmazon($query, $color, $ram) {
        $url = 'https://www.amazon.in/s?k=' . rawurlencode($query);
        $r   = $this->fetchHTML($url, 'https://www.google.com/search?q=' . rawurlencode("amazon.in $query"));
        if (!$r) return null;

        $html  = $r['html'];
        $xpath = $this->createXPath($html);
        $price = 0.0;
        $link  = $url;

        if (!$xpath) return null;
        foreach ($xpath->query('//*[@data-component-type="s-search-result"][@data-asin]') as $card) {
            $asin = $card->getAttribute('data-asin');
            if (!preg_match('/^[A-Z0-9]{10}$/', $asin)) continue;
            $title = $this->cleanText($xpath->evaluate('string(.//h2)', $card));
            if (!PhoneOffers::matches($query, $color, $ram, $title)) continue;
            $price = $this->cleanPrice($xpath->evaluate('string(.//span[contains(@class,"a-price-whole")])', $card));
            if ($price >= 10) return [
                'platform'=>'Amazon', 'productName'=>$title, 'price'=>$price,
                'currency'=>'INR', 'link'=>'https://www.amazon.in/dp/'.$asin,
            ];
        }
        return null;
    }

    // ------------------------------------------------------------------
    // Snapdeal search
    // ------------------------------------------------------------------
    private function searchSnapdeal($query) {
        $url = 'https://www.snapdeal.com/search?keyword=' . rawurlencode($query) . '&sort=rlvncy';
        $r   = $this->fetchHTML($url, 'https://www.google.com/search?q=' . rawurlencode("snapdeal $query"));
        if (!$r) return null;

        $html  = $r['html'];
        $xpath = $this->createXPath($html);
        $price = 0.0;
        $link  = $url;

        $priceText = $this->xpathFirst($xpath, [
            "//span[contains(@class,'product-price') and contains(@class,'lfloat')]",
            "//span[@class='payBlkBig']",
            "//div[contains(@class,'product-price')]",
            "//span[contains(@class,'product-price')]",
        ]);
        $price = $this->cleanPrice($priceText);

        $hrefText = $this->xpathAttr($xpath, [
            "//a[contains(@class,'dp-widget-link')]/@href",
            "//li[contains(@class,'product-tuple-listing')]//a/@href",
            "//div[contains(@class,'product-tuple-image')]//a/@href",
        ]);
        if (!empty($hrefText) && strpos($hrefText, 'http') === 0) {
            $link = $hrefText;
        }

        if ($price <= 0 && preg_match('/["\']\s*sellingPrice\s*["\']\s*:\s*["\']([\d,]+)["\']/', $html, $m)) {
            $price = floatval(str_replace(',', '', $m[1]));
        }

        if ($price < 50) return null;
        error_log("[CrossPlatform/Snapdeal] price=$price");
        return [
            'platform'     => 'Snapdeal',
            'price'        => $price,
            'currency'     => 'INR',
            'availability' => 'In Stock',
            'link'         => $link,
        ];
    }

    // ------------------------------------------------------------------
    // Myntra search (fashion only – skip if product looks non-fashion)
    // ------------------------------------------------------------------
    private function searchMyntra($query) {
        // Myntra is fashion/lifestyle only; skip electronics, appliances and home goods
        $nonFashionWords = [
            // Electronics
            'phone', 'laptop', 'tablet', 'tv', 'camera', 'monitor',
            'processor', 'gpu', 'router', 'speaker', 'headphone',
            'samsung galaxy', 'iphone', 'oneplus', 'pixel', 'ipad', 'macbook',
            '5g', 'snapdragon', 'mediatek', 'charger', 'powerbank', 'earphone',
            // Home appliances
            'refrigerator', 'washing machine', 'air conditioner', 'microwave',
            'ac ', 'iron', 'dry iron', 'steam iron', 'press', 'mixer', 'grinder',
            'juicer', 'blender', 'toaster', 'kettle', 'coffee maker',
            'ceiling fan', 'exhaust fan', 'room heater', 'water purifier',
            'vacuum cleaner', 'air purifier', 'dishwasher', 'induction',
            // Brands not on Myntra
            'havells', 'philips', 'bosch', 'bajaj', 'prestige', 'butterfly',
            'crompton', 'orient', 'usha', 'whirlpool', 'lg ', 'samsung ',
            'godrej', 'voltas', 'hitachi', 'panasonic', 'sony ',
        ];
        $lower = strtolower($query);
        foreach ($nonFashionWords as $w) {
            if (strpos($lower, $w) !== false) return null;
        }

        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($query));
        $url  = 'https://www.myntra.com/' . trim($slug, '-');
        $r    = $this->fetchHTML($url, 'https://www.google.com/search?q=' . rawurlencode("myntra $query"));
        if (!$r) return null;

        $html  = $r['html'];
        $xpath = $this->createXPath($html);
        $price = 0.0;

        $priceText = $this->xpathFirst($xpath, [
            "//span[contains(@class,'product-discountedPrice')]",
            "//span[contains(@class,'pdp-price')]",
            "//div[contains(@class,'pdp-price')]",
        ]);
        $price = $this->cleanPrice($priceText);

        if ($price <= 0 && preg_match('/"discountedPrice"\s*:\s*([\d]+)/i', $html, $m)) {
            $price = floatval($m[1]);
        }
        // NOTE: broad ₹-regex fallback intentionally removed — it matched unrelated
        // page elements (e.g. ₹599 in promotional banners) for non-Myntra products.

        if ($price < 10) return null;
        error_log("[CrossPlatform/Myntra] price=$price");
        return [
            'platform'     => 'Myntra',
            'price'        => $price,
            'currency'     => 'INR',
            'availability' => 'In Stock',
            'link'         => $url,
        ];
    }

    // ------------------------------------------------------------------
    // Shorten a product name to the first 4-5 meaningful words
    // ------------------------------------------------------------------
    private function simplifyName($name) {
        // Strip parenthetical specs: (256GB, Cobalt Violet, ...)
        $name = preg_replace('/\s*\([^)]*\)/', '', $name);
        // Strip trailing words after "with"
        $name = preg_replace('/\s+with\s+.*/i', '', $name);
        // Take first 5 words
        $words = preg_split('/\s+/', trim($name));
        return implode(' ', array_slice($words, 0, 5));
    }
}
?>
