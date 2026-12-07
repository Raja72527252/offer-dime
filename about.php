<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', 'DealSite');
$page_title = 'About Us | ' . $siteName;
$page_description = 'Learn about ' . $siteName . ', our community-driven online deals and coupons platform.';
$canonical_url = url('about.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="card p-4 p-md-5 mx-auto" style="max-width: 820px;">
    <h1 class="h3 fw-bold mb-3">About <?= e($siteName) ?></h1>
    <p class="text-muted-custom mb-3">
        <?= e($siteName) ?> is a community-powered online shopping deals and coupons discovery platform.
        Members and moderators share the best price drops, bank offers, and verified coupon codes across Amazon, Flipkart, Myntra, Ajio, and other trusted stores.
    </p>
    <h2 class="h5 fw-bold mt-3 mb-2">How It Works</h2>
    <ul class="text-muted-custom mb-3">
        <li class="mb-2"><strong>Community Submissions:</strong> Registered users can submit newly spotted deals and offers.</li>
        <li class="mb-2"><strong>Moderation &amp; Quality Review:</strong> Every submission is checked in our moderation queue to filter out spam and expired offers.</li>
        <li><strong>Hot / Cold Voting:</strong> Community votes highlight the best deals and help mark expired offers quickly.</li>
    </ul>
    <p class="text-muted-custom mb-0">
        For feedback, corrections, or partnership inquiries, please reach out via our <a href="<?= e(url('contact.php')) ?>">Contact page</a>.
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
