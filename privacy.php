<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', 'DealSite');
$page_title = 'Privacy Policy | ' . $siteName;
$page_description = $siteName . ' Privacy Policy: user data, cookies, and Google AdSense disclosures.';
$canonical_url = url('privacy.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="card p-4 p-md-5 mx-auto" style="max-width: 820px;">
    <h1 class="h3 fw-bold mb-3">Privacy Policy</h1>
    <p class="small text-muted-custom mb-4">Last updated: <?= date('F Y') ?></p>

    <h2 class="h5 fw-bold mb-2">1. Information We Collect</h2>
    <p class="text-muted-custom mb-3">
        When you register on <?= e($siteName) ?>, we collect your name and email address.
        Passwords are stored using secure one-way hashing (<code>password_hash</code>).
        For security and spam prevention, click and report logs store only a cryptographic hash of IP addresses.
    </p>

    <h2 class="h5 fw-bold mb-2">2. Cookies &amp; Google AdSense</h2>
    <p class="text-muted-custom mb-3">
        Essential HTTP-only session cookies are used for authentication.
        Third-party vendors, including Google, may use cookies to serve ads based on your prior visits to this or other websites.
        You may opt out of personalized advertising by visiting <a href="https://adssettings.google.com" target="_blank" rel="noopener noreferrer">Google Ads Settings</a>.
    </p>

    <h2 class="h5 fw-bold mb-2">3. Third-Party Links</h2>
    <p class="text-muted-custom mb-3">
        This website links to external merchant websites such as Amazon, Flipkart, and Myntra. We are not responsible for the privacy practices of external sites.
    </p>

    <h2 class="h5 fw-bold mb-2">4. Contact &amp; Data Requests</h2>
    <p class="text-muted-custom mb-0">
        For questions about your account data or privacy, please contact us via the <a href="<?= e(url('contact.php')) ?>">Contact page</a>.
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
