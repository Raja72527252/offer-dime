<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', 'DealSite');
$page_title = 'Affiliate Disclosure | ' . $siteName;
$page_description = $siteName . ' Affiliate Disclosure: Amazon Associates and Cuelinks commission details.';
$canonical_url = url('affiliate-disclosure.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="card p-4 p-md-5 mx-auto" style="max-width: 820px;">
    <h1 class="h3 fw-bold mb-3">Affiliate Disclosure</h1>
    <p class="text-muted-custom mb-3">
        Some outbound product links on <?= e($siteName) ?> are affiliate links.
        When you click on these links and make a qualifying purchase, we may earn a small commission through affiliate networks (such as Cuelinks) at no additional cost to you.
    </p>
    <p class="text-muted-custom mb-3">
        <strong>Amazon Associates Disclosure:</strong> As an Amazon Associate, <?= e($siteName) ?> earns from qualifying purchases.
    </p>
    <p class="text-muted-custom mb-0">
        Affiliate relationships do not influence our community deal rankings. User votes and genuine savings determine deal visibility.
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
