    </div><!-- /.container -->
</main>

<?php
$footerSiteName = setting('site_name', 'OfferDime');
$footerCountry = geo_active_country();
$isFooterUs = ($footerCountry === 'US');
$footerCategories = array_slice(get_categories(), 0, 8);
$allFooterStores = array_values(array_filter(get_stores(), static fn (array $s): bool => strtoupper((string) ($s['country'] ?? 'IN')) === $footerCountry));
$footerStores = array_slice(!empty($allFooterStores) ? $allFooterStores : get_stores(), 0, 8);
?>

<footer id="siteFooter" class="site-footer footer-dark mt-5" itemscope itemtype="https://schema.org/WPFooter">
    <div class="footer-accent-line"></div>
    <div class="container py-5">
        <!-- Top Row: Brand Overview + Featured Partner Store Logos -->
        <div class="row g-4 align-items-center pb-4 mb-4 border-bottom footer-divider">
            <div class="col-lg-5">
                <a href="<?= e(geo_region_url('', $footerCountry)) ?>" class="footer-brand-pill text-decoration-none mb-3" title="<?= e($footerSiteName) ?> - Online Deals &amp; Coupons">
                    <img src="<?= e(url('assets/img/logo.png')) ?>" alt="<?= e($footerSiteName) ?>" width="120" height="36" class="footer-logo-img" loading="lazy" decoding="async">
                </a>
                <p class="footer-lead mb-3">
                    <?= $isFooterUs
                        ? 'Discover verified US shopping deals, daily price drops, Rollbacks, and working promo codes across top US retailers &mdash; curated for smart American shoppers.'
                        : 'Discover verified online shopping deals, daily price drops, loot offers, and working promo codes across India&rsquo;s top stores &mdash; curated and voted by smart shoppers.' ?>
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <span class="footer-trust-pill">Verified Offers</span>
                    <span class="footer-trust-pill">Community Voted</span>
                    <span class="footer-trust-pill">Daily Price Drops</span>
                </div>
                <?php $footerContact = seo_business_contact_info(); ?>
                <div class="mt-3 small text-white-50">
                    <?php if ($footerContact['email'] !== ''): ?>
                        <div class="mb-1">Email: <a href="<?= e('mailto:' . $footerContact['email']) ?>" class="link-light text-decoration-none"><?= e($footerContact['email']) ?></a></div>
                    <?php endif; ?>
                    <?php if ($footerContact['phone'] !== '' && $footerContact['phone_href'] !== ''): ?>
                        <div class="mb-1">Phone: <a href="<?= e('tel:' . $footerContact['phone_href']) ?>" class="link-light text-decoration-none"><?= e($footerContact['phone']) ?></a></div>
                    <?php endif; ?>
                    <?php if ($footerContact['address_text'] !== ''): ?>
                        <address class="mb-0 text-white-50" style="font-style: normal;"><?= e($footerContact['address_text']) ?></address>
                    <?php endif; ?>
                    <?php if ($footerContact['email'] === '' && $footerContact['phone'] === ''): ?>
                        <div>Questions? <a href="<?= e(url('contact.php')) ?>" class="link-light">Contact our team</a></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="footer-stores-panel p-3 p-md-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <h2 class="h6 fw-bold text-white mb-0">
                            Featured Shopping Partners &amp; Store Deals
                        </h2>
                        <a href="<?= e(geo_region_url('store', $footerCountry)) ?>" class="small fw-semibold footer-view-all">
                            All Stores &rarr;
                        </a>
                    </div>
                    <div class="footer-store-logos-grid">
                        <?php foreach ($footerStores as $fStore): ?>
                            <?php
                            $stName = (string) $fStore['name'];
                            $stSlug = (string) $fStore['slug'];
                            $stLogo = trim((string) ($fStore['logo'] ?? ''));
                            ?>
                            <a href="<?= e(store_url($stSlug, $footerCountry)) ?>"
                               class="footer-store-card"
                               title="<?= e($stName) ?> Deals, Discount Offers &amp; Coupons">
                                <?php if ($stLogo !== ''): ?>
                                    <img src="<?= e(url($stLogo)) ?>"
                                         alt="<?= e($stName) ?> Deals Logo"
                                         width="140"
                                         height="44"
                                         class="footer-store-logo-img"
                                         loading="lazy">
                                <?php else: ?>
                                    <span class="fw-bold text-dark"><?= e($stName) ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Middle Row: Structured SEO Sitemap Columns -->
        <div class="row g-4 pb-4 mb-4 border-bottom footer-divider">
            <div class="col-6 col-md-3">
                <nav aria-label="Browse Deals Navigation">
                    <h3 class="footer-col-title">Browse Deals</h3>
                    <ul class="list-unstyled footer-links-list mb-0">
                        <li><a href="<?= e(geo_region_url('?tab=hot', $footerCountry)) ?>">Top Brand Deals</a></li>
                        <li><a href="<?= e(geo_region_url('?tab=new', $footerCountry)) ?>">Latest Price Drops</a></li>
                        <li><a href="<?= e(geo_region_url('?tab=trending', $footerCountry)) ?>">Trending Deals</a></li>
                        <?php if ($isFooterUs): ?>
                            <li><a href="<?= e(url('us/deals/under-10')) ?>">Deals Under $10</a></li>
                            <li><a href="<?= e(url('us/deals/under-25')) ?>">Deals Under $25</a></li>
                            <li><a href="<?= e(url('us/sale/black-friday-deals')) ?>">Black Friday US Deals</a></li>
                        <?php else: ?>
                            <li><a href="<?= e(url('deals/earbuds-under-999')) ?>">Earbuds Under &#8377;999</a></li>
                            <li><a href="<?= e(url('deals/smartphones-under-15000')) ?>">Smartphones Under &#8377;15,000</a></li>
                            <li><a href="<?= e(url('sale/amazon-great-indian-festival')) ?>">Amazon Sale Deals</a></li>
                        <?php endif; ?>
                        <li><a href="<?= e(url('post-deal.php')) ?>">Submit a Deal</a></li>
                    </ul>
                </nav>
            </div>

            <div class="col-6 col-md-3">
                <nav aria-label="Deal Categories Navigation">
                    <h3 class="footer-col-title">Top Categories</h3>
                    <ul class="list-unstyled footer-links-list mb-0">
                        <?php foreach ($footerCategories as $fCat): ?>
                            <li>
                                <a href="<?= e(category_url((string) $fCat['slug'], $footerCountry)) ?>">
                                    <?= e((string) $fCat['name']) ?> Deals
                                </a>
                            </li>
                        <?php endforeach; ?>
                        <li><a href="<?= e(geo_region_url('category', $footerCountry)) ?>">All Deal Categories</a></li>
                    </ul>
                </nav>
            </div>

            <div class="col-6 col-md-3">
                <nav aria-label="Partner Stores Navigation">
                    <h3 class="footer-col-title"><?= $isFooterUs ? 'Top US Stores' : 'Top Indian Stores' ?></h3>
                    <ul class="list-unstyled footer-links-list mb-0">
                        <?php foreach ($footerStores as $fStore): ?>
                            <li>
                                <a href="<?= e(store_url((string) $fStore['slug'], $footerCountry)) ?>">
                                    <?= e((string) $fStore['name']) ?> <?= $isFooterUs ? 'US Deals' : 'India Offers' ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                        <li><a href="<?= e(geo_region_url('store', $footerCountry)) ?>">Browse All Stores</a></li>
                        <li><a href="<?= e(geo_region_url('search', $footerCountry)) ?>">Search Deals &amp; Coupons</a></li>
                    </ul>
                </nav>
            </div>

            <div class="col-6 col-md-3">
                <nav aria-label="Company and Legal Navigation">
                    <h3 class="footer-col-title">About &amp; Legal</h3>
                    <ul class="list-unstyled footer-links-list mb-0">
                        <li><a href="<?= e(url('about.php')) ?>">About <?= e($footerSiteName) ?></a></li>
                        <li><a href="<?= e(url('contact.php')) ?>">Contact Us</a></li>
                        <li><a href="<?= e(url('privacy.php')) ?>">Privacy Policy</a></li>
                        <li><a href="<?= e(url('disclaimer.php')) ?>">Disclaimer</a></li>
                        <li><a href="<?= e(url('affiliate-disclosure.php')) ?>">Affiliate Disclosure</a></li>
                        <li><a href="<?= e(url('sitemap.xml')) ?>">XML Sitemap</a></li>
                        <li><a href="<?= e(geo_region_url('feed.xml', $footerCountry)) ?>">RSS Feed</a></li>
                    </ul>
                </nav>
            </div>
        </div>

        <!-- Bottom Row: Affiliate Disclosure & Copyright -->
        <div class="row g-3 align-items-center">
            <div class="col-lg-8">
                <p class="footer-disclosure mb-0">
                    <strong>Affiliate Disclosure:</strong> <?= e($footerSiteName) ?> is an independent community deals platform. When you purchase through merchant links on our site, we may earn an affiliate commission at no extra cost to you. Product prices and availability are accurate as of the time posted and may change.
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <div class="small text-white-50">
                    &copy; <?= date('Y') ?> <strong class="text-white"><?= e($footerSiteName) ?></strong>. All rights reserved.
                </div>
            </div>
        </div>
    </div>
</footer>

<!-- Floating Scroll Action Buttons (Bottom-Left Footer / Bottom-Right Top) -->
<button type="button"
        id="scrollToFooterBtn"
        class="floating-nav-btn floating-nav-left"
        aria-label="Jump to Footer"
        title="Jump to Footer">
    &darr; Footer
</button>

<button type="button"
        id="scrollToTopBtn"
        class="floating-nav-btn floating-nav-right"
        aria-label="Back to Top"
        title="Back to Top">
    &uarr; Top
</button>

<!-- Mobile Fixed Bottom Navigation -->
<nav class="mobile-bottom-nav d-lg-none" aria-label="Mobile navigation">
    <a href="<?= e(geo_region_url('', $footerCountry)) ?>" class="mobile-bottom-link <?= ($currentScript === 'index.php') ? 'active' : '' ?>">
        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path d="M3 9.5 12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5Z"></path>
        </svg>
        <span>Home</span>
    </a>
    <a href="<?= e(geo_region_url('category', $footerCountry)) ?>" class="mobile-bottom-link <?= ($currentScript === 'category.php') ? 'active' : '' ?>">
        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <rect x="3" y="3" width="7" height="7" rx="1"></rect>
            <rect x="14" y="3" width="7" height="7" rx="1"></rect>
            <rect x="3" y="14" width="7" height="7" rx="1"></rect>
            <rect x="14" y="14" width="7" height="7" rx="1"></rect>
        </svg>
        <span>Categories</span>
    </a>
    <a href="<?= e(url('post-deal.php')) ?>" class="mobile-bottom-link mobile-bottom-post">
        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="9"></circle>
            <path d="M12 8v8M8 12h8"></path>
        </svg>
        <span>+ Post</span>
    </a>
    <a href="<?= e(url('profile.php')) ?>" class="mobile-bottom-link <?= ($currentScript === 'profile.php') ? 'active' : '' ?>">
        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <circle cx="12" cy="8" r="4"></circle>
            <path d="M4 20c0-4 3.6-6 8-6s8 2 8 6"></path>
        </svg>
        <span>Profile</span>
    </a>
</nav>

<?php if (!is_logged_in()): ?>
<!-- Unified Auth Popup Modal (Login, Google Signup/Register, Gmail OTP Forgot Password) -->
<div class="modal fade" id="authModal" tabindex="-1" aria-labelledby="authModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-0 pb-0 pt-4 px-4 align-items-start">
                <div class="w-100 text-center ps-3">
                    <img src="<?= e(url('assets/img/logo.png')) ?>" alt="<?= e($footerSiteName) ?>" class="site-logo-img mx-auto mb-2" style="height: 36px;">
                    <h2 class="h5 fw-bold mb-1" id="authModalLabel">Welcome to <?= e($footerSiteName) ?></h2>
                    <p class="small text-muted-custom mb-0" id="authModalSubtitle">Sign in or register in seconds</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body px-4 pt-3 pb-4">
                <!-- Mode Switcher Tabs (Login / Register) -->
                <div class="nav nav-pills nav-fill auth-modal-tabs mb-3 p-1 rounded-3 bg-light" id="authModalTabNav" role="tablist">
                    <button type="button" class="nav-link active fw-semibold small py-2" data-auth-switch="login">Log In</button>
                    <button type="button" class="nav-link fw-semibold small py-2" data-auth-switch="register">Register</button>
                </div>

                <!-- Dynamic Inline Feedback -->
                <div id="authModalAlert" class="alert d-none py-2 small mb-3" role="alert"></div>

                <!-- Panel 1: Login (Google + Password OR Gmail SMTP OTP) -->
                <div id="authPanelLogin" data-auth-panel="login">
                    <?= render_google_auth_button('Continue with Google') ?>

                    <div class="btn-group btn-group-sm w-100 mb-3" id="authLoginMethodNav" role="group" aria-label="Login Method">
                        <button type="button" class="btn btn-outline-secondary active fw-semibold" data-login-method="password">Password</button>
                        <button type="button" class="btn btn-outline-secondary fw-semibold" data-login-method="otp">Gmail OTP (No Password)</button>
                    </div>

                    <div id="authLoginPasswordWrap">
                        <form id="authLoginForm" novalidate>
                            <div class="mb-3">
                                <label for="modalLoginEmail" class="form-label fw-semibold small">Email Address</label>
                                <input type="email" id="modalLoginEmail" name="email" class="form-control"
                                       placeholder="you@gmail.com" autocomplete="email" required>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label for="modalLoginPassword" class="form-label fw-semibold small mb-0">Password</label>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small fw-semibold"
                                            style="color: var(--primary);" data-auth-switch="forgot">
                                        Forgot password?
                                    </button>
                                </div>
                                <div class="input-group">
                                    <input type="password" id="modalLoginPassword" name="password" class="form-control"
                                           placeholder="Enter your password" autocomplete="current-password" required>
                                    <button type="button" class="btn password-toggle-btn" data-toggle-password="modalLoginPassword" aria-label="Show password">
                                        <svg class="icon-eye-open" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                            <circle cx="12" cy="12" r="3"></circle>
                                        </svg>
                                        <svg class="icon-eye-closed d-none" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                            <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                            <path d="M1 1l22 22"></path>
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary-custom w-100 py-2 mt-3" data-submit-label="Log In">
                                Log In
                            </button>
                        </form>
                    </div>

                    <div id="authLoginOtpWrap" class="d-none">
                        <form id="authLoginOtpSendForm" novalidate>
                            <div class="mb-3">
                                <label for="modalLoginOtpEmail" class="form-label fw-semibold small">Gmail / Email Address</label>
                                <input type="email" id="modalLoginOtpEmail" name="email" class="form-control"
                                       placeholder="you@gmail.com" autocomplete="email" required>
                                <div class="form-text small">Receive a 6-digit login code on your Gmail — works for new &amp; existing accounts.</div>
                            </div>

                            <button type="submit" class="btn btn-primary-custom w-100 py-2" data-submit-label="Send Login OTP to Gmail">
                                Send Login OTP to Gmail
                            </button>
                        </form>

                        <form id="authLoginOtpVerifyForm" class="d-none" novalidate>
                            <div class="d-flex justify-content-between align-items-center bg-light border rounded-3 px-3 py-2 mb-3 small">
                                <span class="text-truncate me-2">OTP sent to <strong id="loginOtpEmailDisplay"></strong></span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none flex-shrink-0" id="loginOtpChangeEmailBtn">Change</button>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label for="modalLoginOtpCode" class="form-label fw-semibold small mb-0">6-Digit Gmail OTP</label>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small fw-semibold"
                                            style="color: var(--primary);" id="loginOtpResendBtn">
                                        Resend OTP
                                    </button>
                                </div>
                                <input type="text" id="modalLoginOtpCode" name="otp" class="form-control text-center fw-bold fs-5"
                                       style="letter-spacing: 0.35em;" inputmode="numeric" maxlength="6" placeholder="000000" required>
                            </div>

                            <button type="submit" class="btn btn-primary-custom w-100 py-2" data-submit-label="Verify OTP &amp; Log In">
                                Verify OTP &amp; Log In
                            </button>
                        </form>
                    </div>

                    <p class="text-center small text-muted-custom mt-3 mb-0">
                        Don&rsquo;t have an account?
                        <button type="button" class="btn btn-link btn-sm p-0 fw-semibold text-decoration-none align-baseline"
                                style="color: var(--primary);" data-auth-switch="register">
                            Register
                        </button>
                    </p>
                </div>

                <!-- Panel 2: Register (Direct Google Signup + Email Signup) -->
                <?php $requireRegOtp = setting('email_verify_on_register', '0') === '1'; ?>
                <div id="authPanelRegister" data-auth-panel="register" class="d-none">
                    <?= render_google_auth_button('Continue with Google') ?>

                    <form id="authRegisterForm" data-require-otp="<?= $requireRegOtp ? '1' : '0' ?>" novalidate>
                        <div class="mb-2">
                            <label for="modalRegName" class="form-label fw-semibold small">Full Name</label>
                            <input type="text" id="modalRegName" name="name" class="form-control"
                                   placeholder="e.g. Rahul Sharma" maxlength="80" autocomplete="name" required>
                        </div>

                        <div class="mb-2">
                            <label for="modalRegEmail" class="form-label fw-semibold small">Gmail / Email Address</label>
                            <input type="email" id="modalRegEmail" name="email" class="form-control"
                                   placeholder="you@gmail.com" maxlength="190" autocomplete="email" required>
                        </div>

                        <div class="mb-2">
                            <label for="modalRegPassword" class="form-label fw-semibold small">Password</label>
                            <div class="input-group">
                                <input type="password" id="modalRegPassword" name="password" class="form-control"
                                       placeholder="Min 8 characters + 1 number" autocomplete="new-password" required>
                                <button type="button" class="btn password-toggle-btn" data-toggle-password="modalRegPassword" aria-label="Show password">
                                    <svg class="icon-eye-open" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                    <svg class="icon-eye-closed d-none" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                        <path d="M1 1l22 22"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label for="modalRegConfirm" class="form-label fw-semibold small">Confirm Password</label>
                            <div class="input-group">
                                <input type="password" id="modalRegConfirm" name="confirm_password" class="form-control"
                                       placeholder="Re-enter your password" autocomplete="new-password" required>
                                <button type="button" class="btn password-toggle-btn" data-toggle-password="modalRegConfirm" aria-label="Show password">
                                    <svg class="icon-eye-open" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                    <svg class="icon-eye-closed d-none" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                        <path d="M1 1l22 22"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3 mt-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" id="modalRegTerms" name="terms" checked>
                                <label class="form-check-label small" for="modalRegTerms">
                                    I agree to the <a href="<?= e(url('privacy.php')) ?>" target="_blank">Privacy Policy</a> and
                                    <a href="<?= e(url('disclaimer.php')) ?>" target="_blank">Terms</a>
                                </label>
                            </div>
                        </div>

                        <?php if ($requireRegOtp): ?>
                            <div id="modalRegOtpWrap" class="mb-3 d-none p-2 rounded border bg-light">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label for="modalRegOtp" class="form-label fw-semibold small mb-0">6-Digit Email Verification OTP</label>
                                    <button type="button" id="modalRegResendOtpBtn" class="btn btn-link btn-sm p-0 small text-decoration-none">Resend OTP</button>
                                </div>
                                <input type="text" id="modalRegOtp" name="otp" class="form-control text-center fw-bold"
                                       inputmode="numeric" maxlength="6" placeholder="Enter 6-digit OTP" style="letter-spacing:4px;">
                            </div>
                        <?php endif; ?>

                        <?php $regSubmitLabel = $requireRegOtp ? 'Send Verification OTP' : 'Create Account (+50 Bonus Dimes)'; ?>
                        <button type="submit" id="modalRegSubmitBtn" class="btn btn-primary-custom w-100 py-2" data-submit-label="<?= e($regSubmitLabel) ?>">
                            <?= e($regSubmitLabel) ?>
                        </button>
                    </form>

                    <p class="text-center small text-muted-custom mt-3 mb-0">
                        Already have an account?
                        <button type="button" class="btn btn-link btn-sm p-0 fw-semibold text-decoration-none align-baseline"
                                style="color: var(--primary);" data-auth-switch="login">
                            Log In
                        </button>
                    </p>
                </div>

                <!-- Panel 3: Forgot Password (6-Digit OTP to Gmail) -->
                <div id="authPanelForgot" data-auth-panel="forgot" class="d-none">
                    <!-- Step 1: Enter Gmail / Email -->
                    <form id="authForgotSendForm" novalidate>
                        <div class="mb-3">
                            <label for="modalForgotEmail" class="form-label fw-semibold small">Registered Gmail / Email Address</label>
                            <input type="email" id="modalForgotEmail" name="email" class="form-control"
                                   placeholder="you@gmail.com" autocomplete="email" required>
                            <div class="form-text small">We will send a 6-digit verification OTP to your Gmail.</div>
                        </div>

                        <button type="submit" class="btn btn-primary-custom w-100 py-2" data-submit-label="Send OTP to Gmail">
                            Send OTP to Gmail
                        </button>
                    </form>

                    <!-- Step 2: Enter OTP + New Password -->
                    <form id="authForgotResetForm" class="d-none" novalidate>
                        <div class="d-flex justify-content-between align-items-center bg-light border rounded-3 px-3 py-2 mb-3 small">
                            <span class="text-truncate me-2">OTP sent to <strong id="forgotEmailDisplay"></strong></span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none flex-shrink-0" id="forgotChangeEmailBtn">Change</button>
                        </div>

                        <div class="mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="modalForgotOtp" class="form-label fw-semibold small mb-0">6-Digit Gmail OTP</label>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small fw-semibold"
                                        style="color: var(--primary);" id="forgotResendOtpBtn">
                                    Resend OTP
                                </button>
                            </div>
                            <input type="text" id="modalForgotOtp" name="otp" class="form-control text-center fw-bold fs-5"
                                   style="letter-spacing: 0.35em;" inputmode="numeric" maxlength="6" placeholder="000000" required>
                        </div>

                        <div class="mb-2">
                            <label for="modalForgotNewPass" class="form-label fw-semibold small">New Password</label>
                            <div class="input-group">
                                <input type="password" id="modalForgotNewPass" name="new_password" class="form-control"
                                       placeholder="Min 8 characters + 1 number" autocomplete="new-password" required>
                                <button type="button" class="btn password-toggle-btn" data-toggle-password="modalForgotNewPass" aria-label="Show password">
                                    <svg class="icon-eye-open" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                    <svg class="icon-eye-closed d-none" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                        <path d="M1 1l22 22"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="modalForgotConfirmPass" class="form-label fw-semibold small">Confirm New Password</label>
                            <input type="password" id="modalForgotConfirmPass" name="confirm_password" class="form-control"
                                   placeholder="Re-enter new password" autocomplete="new-password" required>
                        </div>

                        <button type="submit" class="btn btn-primary-custom w-100 py-2" data-submit-label="Verify OTP &amp; Reset Password">
                            Verify OTP &amp; Reset Password
                        </button>
                    </form>

                    <p class="text-center small text-muted-custom mt-3 mb-0">
                        Remember your password?
                        <button type="button" class="btn btn-link btn-sm p-0 fw-semibold text-decoration-none align-baseline"
                                style="color: var(--primary);" data-auth-switch="login">
                            &larr; Back to Log In
                        </button>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$tgPopupHandle = ltrim(trim(setting('telegram_channel_id')), '@');
$tgPopupUrl = (!$isFooterUs && $tgPopupHandle !== '' && preg_match('/^[a-zA-Z0-9_]{4,}$/', $tgPopupHandle))
    ? ('https://t.me/' . $tgPopupHandle)
    : '';
?>
<?php if ($tgPopupUrl !== ''): ?>
<!-- Telegram Join Popup Modal (Auto-shows on initial visit, mobile responsive with Close button) -->
<div class="modal fade tg-join-modal" id="telegramJoinModal" tabindex="-1" aria-labelledby="telegramJoinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content tg-join-card border-0 shadow-lg overflow-hidden">
            <div class="tg-join-hero text-center position-relative px-4 pt-4 pb-3">
                <button type="button"
                        class="btn-close btn-close-white tg-join-close-btn"
                        data-bs-dismiss="modal"
                        aria-label="Close Telegram Popup"
                        data-tg-popup-close></button>

                <div class="tg-join-icon-ring mx-auto mb-2" aria-hidden="true">
                    <svg width="28" height="28" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M9.78 18.65l.28-4.23 7.68-6.92c.34-.31-.07-.46-.52-.19L7.74 13.3 3.64 12c-.88-.25-.89-.86.2-1.3l15.97-6.16c.73-.33 1.43.18 1.15 1.3l-2.72 12.81c-.19.91-.74 1.13-1.5.71L12.6 16.3l-1.99 1.93c-.23.23-.42.42-.83.42z"/>
                    </svg>
                </div>

                <h2 class="h5 fw-bold text-white mb-1" id="telegramJoinModalLabel">
                    Get Instant Loot Deals on Telegram!
                </h2>
                <p class="small text-white-50 mb-0">
                    Fastest price-drop &amp; flash sale updates before stock sells out
                </p>
            </div>

            <div class="modal-body px-3 px-sm-4 py-3 text-center">
                <div class="d-flex flex-wrap justify-content-center gap-1 gap-sm-2 mb-3">
                    <span class="tg-join-pill">&#9889; Instant Alerts</span>
                    <span class="tg-join-pill">&#128293; ₹1 &amp; ₹99 Loots</span>
                    <span class="tg-join-pill">&#127974; Bank Offers</span>
                </div>

                <p class="small text-muted-custom mb-3 tg-join-desc">
                    Join <strong>@<?= e($tgPopupHandle) ?></strong> on Telegram for real-time Amazon, Flipkart, Myntra &amp; Ajio loot deals straight to your phone.
                </p>

                <a href="<?= e($tgPopupUrl) ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn tg-join-cta w-100 py-2 mb-2"
                   data-tg-popup-join>
                    Join @<?= e($tgPopupHandle) ?> Telegram &rarr;
                </a>

                <button type="button"
                        class="btn btn-light border btn-sm w-100 text-muted-custom"
                        data-bs-dismiss="modal"
                        data-tg-popup-close>
                    Close / Maybe Later
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Bootstrap 5 Bundle JS (Local) -->
<script src="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<!-- Site JS -->
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
<?php
$cuePubIdFooter = function_exists('cuelinks_get_channel_id') ? cuelinks_get_channel_id() : trim(setting('cuelinks_id'));
if ($cuePubIdFooter !== '' && ctype_digit($cuePubIdFooter) && setting('cuelinks_js_enabled', '1') === '1'):
?>
<script type="text/javascript">
    var cId = <?= json_encode($cuePubIdFooter) ?>;
    (function(d, t) {
        var s = d.createElement(t);
        s.type = 'text/javascript';
        s.async = true;
        s.src = 'https://cdn0.cuelinks.com/js/cuelinksv2.js';
        var x = d.getElementsByTagName(t)[0];
        if (x && x.parentNode) x.parentNode.insertBefore(s, x);
    })(document, 'script');
</script>
<?php endif; ?>
<?php
// Release PHP session lock immediately after HTML output so background tasks never block concurrent requests
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$reqMethodFooter = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uaFooter = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$isBotFooter = ($uaFooter === '' || preg_match('/bot|crawl|spider|slurp|meta-externalagent|facebookexternalhit|googleother|bingbot|yandex|gptbot|claudebot|curl|wget/i', $uaFooter) === 1);
$canScheduleBgRotation = (
    $reqMethodFooter === 'GET'
    && http_response_code() < 400
    && !defined('SKIP_BG_ROTATION')
    && !$isBotFooter
    && isset($pdo)
    && $pdo instanceof PDO
);

if ($canScheduleBgRotation) {
    if (function_exists('cuelinks_maybe_schedule_background_rotation')) {
        cuelinks_maybe_schedule_background_rotation($pdo);
    }
    if (function_exists('us_maybe_schedule_background_rotation')) {
        us_maybe_schedule_background_rotation($pdo);
    }
}
?>
</body>
</html>
