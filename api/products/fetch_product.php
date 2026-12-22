<?php
// api/products/fetch_product.php
// Scrapes the submitted product URL with the native platform scraper, then searches
// Flipkart/Snapdeal/Amazon for the same product to build a multi-platform comparison.
// Returns prices + computed AI score + recommendation to the Android app.

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../scrapers/BaseScraper.php';
require_once __DIR__ . '/../../scrapers/AmazonScraper.php';
require_once __DIR__ . '/../../scrapers/FlipkartScraper.php';
require_once __DIR__ . '/../../scrapers/SnapdealScraper.php';
require_once __DIR__ . '/../../scrapers/MyntraScraper.php';
require_once __DIR__ . '/../../scrapers/PoorvikaScraper.php';
require_once __DIR__ . '/../../scrapers/RelianceDigitalScraper.php';
require_once __DIR__ . '/../../scrapers/iPlanetScraper.php';
require_once __DIR__ . '/../../scrapers/VijaySalesScraper.php';
require_once __DIR__ . '/../../scrapers/CromaScraper.php';
require_once __DIR__ . '/../../scrapers/PriceAggregatorScraper.php';
require_once __DIR__ . '/../../scrapers/CrossPlatformScraper.php';

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

ini_set('memory_limit', '512M');
set_time_limit(120);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$user  = requireAuth();
$input = json_decode(file_get_contents('php://input'), true);

$productUrl   = trim($input['productUrl']   ?? '');
$forceRefresh = (bool)($input['forceRefresh'] ?? false);

if (empty($productUrl) || !filter_var($productUrl, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Valid product URL is required']);
    exit;
}

// ----- Platform detection -----
$supported = [
    'amazon'   => 'amazon',
    'amzn'     => 'amazon',
    'flipkart' => 'flipkart',
    'snapdeal' => 'snapdeal',
    'myntra'   => 'myntra',
    'poorvika' => 'poorvika',
    'iplanet'  => 'iplanet',
];

$host     = strtolower(parse_url($productUrl, PHP_URL_HOST) ?? '');
$platform = null;
foreach ($supported as $fragment => $label) {
    if (strpos($host, $fragment) !== false) {
        $platform = $label;
        break;
    }
}

if ($platform === null) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => 'Unsupported platform. Supported: Amazon, Flipkart, Snapdeal, Myntra',
    ]);
    exit;
}

$db      = Database::getConnection();
$urlHash = hash('sha256', $productUrl);

// ----- Cache check -----
if (!$forceRefresh) {
    $cacheStmt = $db->prepare(
        'SELECT scraped_data FROM price_cache WHERE url_hash = ? AND (expires_at IS NULL OR expires_at > CURRENT_TIMESTAMP)'
    );
    $cacheStmt->execute([$urlHash]);
    $cached = $cacheStmt->fetch();
    $data = $cached ? json_decode($cached['scraped_data'], true) : null;
    if (($data['comparisonVersion'] ?? 0) === 2 && !empty($data['productName'])) {
        $db->prepare('UPDATE price_cache SET hit_count = hit_count + 1 WHERE url_hash = ?')
           ->execute([$urlHash]);
        $data['fromCache'] = true;
        echo json_encode(['success' => true, 'data' => $data]);
        exit;
    }
}

// ----- Primary platform scrape -----
$startTime = microtime(true);

switch ($platform) {
    case 'amazon':   $scraper = new AmazonScraper();   break;
    case 'flipkart': $scraper = new FlipkartScraper(); break;
    case 'snapdeal': $scraper = new SnapdealScraper(); break;
    case 'myntra':   $scraper = new MyntraScraper();   break;
    case 'poorvika': $scraper = new PoorvikaScraper(); break;
    case 'iplanet':  $scraper = new iPlanetScraper();  break;
}
$primary = $scraper->scrape($productUrl);

$responseTimeMs = (int)round((microtime(true) - $startTime) * 1000);

// Log attempt
$logStmt = $db->prepare(
    'INSERT INTO scrape_requests (user_id, product_url, request_ip, success, response_time_ms, error_message)
     VALUES (?, ?, ?, ?, ?, ?)'
);

if (!$primary['success']) {
    $errMsg = $primary['error'] ?? 'Scraper returned no data';
    $logStmt->execute([$user['user_id'], $productUrl, $_SERVER['REMOTE_ADDR'] ?? null, 0, $responseTimeMs, $errMsg]);
    // Don't exit! We still want to try cross-platform search if we can guess the name
    error_log("[fetch_product] Primary scrape failed: $errMsg. Trying search fallback.");
} else {
    $logStmt->execute([$user['user_id'], $productUrl, $_SERVER['REMOTE_ADDR'] ?? null, 1, $responseTimeMs, null]);
}

// Try to get product name from URL if scraper failed
$productName  = $primary['productName']  ?? null;
if (!$productName) {
    // Guess from URL path
    $path = parse_url($productUrl, PHP_URL_PATH);
    $slug = trim($path, '/');
    if ($platform === 'amazon' && !preg_match('~^/([^/]+-[^/]+)/dp/~i', $path)) {
        http_response_code(502);
        echo json_encode(['success' => false, 'error' => $primary['error'] ?? 'Amazon did not return product details.']);
        exit;
    } elseif (strpos($slug, 'dp/') !== false) {
        $parts = explode('/', $slug);
        $productName = str_replace('-', ' ', $parts[0]);
    } else {
        $productName = str_replace(['-', '_'], ' ', basename($path));
    }
}
$productName = $productName ?: 'Unknown Product';
$productImage = $primary['productImage'] ?? null;

// Primary price entry
$prices = [];
if ($primary['success'] && isset($primary['price'])) {
    $prices[] = [
        'platform'     => $primary['platform'],
        'price'        => (float)$primary['price'],
        'currency'     => $primary['currency']     ?? 'INR',
        'availability' => $primary['availability'] ?? 'In Stock',
        'link'         => $primary['link']         ?? $productUrl,
    ];
}

// ----- Cross-platform search -----
// Query direct stores and aggregators together, even when two prices are already available.
try {
    $extras = (new CrossPlatformScraper())->searchAll($productName, $platform);

    foreach ($extras as $ex) {
        if (empty($productImage) && !empty($ex['image'])) {
            $productImage = $ex['image'];
        }
        if (!empty($ex['price']) && $ex['price'] >= 10) {
            $prices[] = [
                'platform'     => $ex['platform'],
                'price'        => (float)$ex['price'],
                'currency'     => $ex['currency']     ?? 'INR',
                'availability' => $ex['availability'] ?? 'In Stock',
                'link'         => $ex['link']         ?? '',
            ];
        }
    }
} catch (Throwable $e) {
    error_log('[fetch_product] cross-platform error: ' . $e->getMessage());
}

error_log('[fetch_product] Found ' . count($prices) . ' total price points.');

// ----- Deduplicate by platform (keep lowest price per platform) -----
$byPlatform = [];
foreach ($prices as $pe) {
    $key = strtolower($pe['platform']);
    if (!isset($byPlatform[$key]) || $pe['price'] < $byPlatform[$key]['price']) {
        $byPlatform[$key] = $pe;
    }
}
$prices = array_values($byPlatform);

// ----- Sort ascending -----
usort($prices, fn($a, $b) => $a['price'] <=> $b['price']);

// ----- Calculation -----
if (empty($prices)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'No pricing information found for this product.']);
    exit;
}

$minPrice = $prices[0]['price'];
$maxPrice = $prices[count($prices) - 1]['price'];
$avgPrice = array_sum(array_column($prices, 'price')) / count($prices);
$savings  = round($maxPrice - $minPrice, 2);

$bestPrice = [
    'platform' => $prices[0]['platform'],
    'price'    => $minPrice,
    'savings'  => $savings,
];

// ----- Compute AI Score -----
$platformCount = count($prices);
$variance      = $maxPrice > 0 ? ($maxPrice - $minPrice) / $maxPrice : 0;

$aiScore = 65;
$aiScore += min($platformCount * 5, 25);   // +5 per platform up to +25
if ($variance < 0.05)       $aiScore += 5; // consistent pricing  
elseif ($variance > 0.20)   $aiScore -= 5; // big price gap
if ($platformCount >= 3)    $aiScore += 5; // well-researched

$aiScore = max(60, min(95, $aiScore));

if      ($aiScore >= 85) $aiLabel = 'Highly Recommended';
elseif  ($aiScore >= 75) $aiLabel = 'Good Buy';
else                     $aiLabel = 'Fair Deal';

$recommendation = sprintf(
    'Buy on %s — cheapest at ₹%s. Compared across %d platform%s.',
    $prices[0]['platform'],
    number_format($minPrice, 0, '.', ','),
    $platformCount,
    $platformCount > 1 ? 's' : ''
);

// ----- Upsert product record -----
$existStmt = $db->prepare('SELECT product_id FROM products WHERE url_hash = ?');
$existStmt->execute([$urlHash]);
$existing = $existStmt->fetch();

if ($existing) {
    $productId = (int)$existing['product_id'];
    $db->prepare(
        'UPDATE products SET product_name = ?, product_image_url = ?,
         last_scraped_at = CURRENT_TIMESTAMP, scrape_count = scrape_count + 1 WHERE product_id = ?'
    )->execute([$productName, $productImage, $productId]);
} else {
    $ins = $db->prepare(
        'INSERT INTO products (original_url, url_hash, product_name, product_image_url) VALUES (?, ?, ?, ?)'
    );
    $ins->execute([$productUrl, $urlHash, $productName, $productImage]);
    $productId = (int)$db->lastInsertId();
}

// ----- Insert price history -----
$priceStmt = $db->prepare(
    'INSERT INTO prices (product_id, platform, price, currency, availability, product_link)
     VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ($prices as $pe) {
    $priceStmt->execute([
        $productId,
        $pe['platform'],
        $pe['price'],
        $pe['currency'],
        $pe['availability'],
        $pe['link'],
    ]);
}

// ----- Build response -----
$responseData = [
    'comparisonVersion' => 2,
    'productId'      => $productId,
    'productName'    => $productName,
    'productImage'   => $productImage,
    'prices'         => $prices,
    'bestPrice'      => $bestPrice,
    'averagePrice'   => round($avgPrice, 2),
    'totalResults'   => count($prices),
    'aiScore'        => $aiScore,
    'aiLabel'        => $aiLabel,
    'recommendation' => $recommendation,
    'flashSavings'   => $savings,
    'lastUpdated'    => date('c'),
    'fromCache'      => false,
];

// ----- Cache (1 hour) -----
$db->prepare(
    Database::isPortable() ?
    "INSERT INTO price_cache (url_hash, scraped_data, expires_at)
     VALUES (?, ?, datetime('now', '+1 hour'))
     ON CONFLICT(url_hash) DO UPDATE SET scraped_data=excluded.scraped_data,
     expires_at=excluded.expires_at, cached_at=CURRENT_TIMESTAMP, hit_count=0" :
    'INSERT INTO price_cache (url_hash, scraped_data, expires_at)
     VALUES (?, ?, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 HOUR))
     ON DUPLICATE KEY UPDATE
       scraped_data = VALUES(scraped_data),
       expires_at   = VALUES(expires_at),
       cached_at    = CURRENT_TIMESTAMP,
       hit_count    = 0'
)->execute([$urlHash, json_encode($responseData)]);

echo json_encode(['success' => true, 'data' => $responseData]);
