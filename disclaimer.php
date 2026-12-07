<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', 'DealSite');
$page_title = 'Disclaimer | ' . $siteName;
$page_description = $siteName . ' Disclaimer regarding deal pricing, stock availability, and merchant terms.';
$canonical_url = url('disclaimer.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="card p-4 p-md-5 mx-auto" style="max-width: 820px;">
    <h1 class="h3 fw-bold mb-3">Disclaimer</h1>
    <p class="text-muted-custom mb-3">
        All deals, coupon codes, discounts, and prices listed on <?= e($siteName) ?> are provided for informational purposes only.
        Online retailers may change prices, modify terms, or end promotions at any time without prior notice.
    </p>
    <p class="text-muted-custom mb-3">
        We do not guarantee product quality, warranty, shipping, or merchant customer support.
        Please verify the final price, bank offer terms, and seller details on the merchant website before placing an order.
    </p>
    <p class="text-muted-custom mb-0">
        All product names, trademarks, and brand logos belong to their respective owners.
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
