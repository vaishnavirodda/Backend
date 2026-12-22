<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../scrapers/PhoneOffers.php';
require_once __DIR__.'/../scrapers/CromaScraper.php';

function checkComparison($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

$variant = PhoneOffers::variant('Samsung Galaxy S25 Ultra 5G AI Smartphone (Titanium Silverblue, 12GB RAM, 256GB Storage)');
checkComparison($variant === ['Samsung Galaxy S25 Ultra 256GB','Titanium Silverblue','12'], 'Amazon variant');
checkComparison($variant === PhoneOffers::variant('Samsung Galaxy S25 Ultra 5G (Titanium Silverblue, 256 GB) (12 GB RAM)'), 'Flipkart variant');
[$model,$color,$ram] = $variant;
$title = 'Samsung Galaxy S25 Ultra 5G, Titanium Silverblue, 256 GB, 12 GB RAM';
checkComparison(PhoneOffers::matches($model,$color,$ram,$title), 'Exact match');
foreach (['256'=>'512','12'=>'8','Silverblue'=>'Black','Ultra'=>'Plus','S25'=>'S25 Case'] as $old=>$new) {
    checkComparison(!PhoneOffers::matches($model,$color,$ram,str_replace($old,$new,$title)), "Reject $new");
}

class ListingFixture extends CromaScraper {
    public function fetchHTML($url, $referrer = '') {
        $items = [];
        foreach (['InStock','OutOfStock'] as $stock) {
            $items[] = ['@type'=>'Product','name'=>'Example','url'=>'/p/123',
                'offers'=>['price'=>100,'priceCurrency'=>'INR','availability'=>'https://schema.org/'.$stock]];
        }
        return ['html'=>'<script type="application/ld+json">'.json_encode($items).'</script>'];
    }
}
$offers = (new ListingFixture())->search('Example');
checkComparison(count($offers) === 1 && $offers[0]['link'] === 'https://www.croma.com/p/123', 'Stock and URL check');
echo "Comparison checks passed\n";
