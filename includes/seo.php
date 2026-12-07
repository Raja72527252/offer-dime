<?php
/**
 * Centralized Technical & Programmatic SEO Helper for OfferDime (en-IN / India).
 * Handles render_seo_head(), clean canonicalization, robots rules, JSON-LD schemas,
 * rich Indian deal summaries, Store/Category guides & FAQs, and evergreen hubs.
 */

/**
 * Cleanly truncate text at word boundaries without exceeding $maxLen characters.
 */
function seo_truncate_text(string $text, int $maxLen = 155): string
{
    $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxLen) {
        return $clean;
    }

    $slice = mb_substr($clean, 0, max(1, $maxLen - 1), 'UTF-8');
    $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
    if ($lastSpace !== false && $lastSpace >= (int) floor($maxLen * 0.6)) {
        $slice = mb_substr($slice, 0, $lastSpace, 'UTF-8');
    }

    return rtrim($slice, " \t\n\r\0\x0B.,:-") . '…';
}

/**
 * Keep SEO titles concise (~60-65 chars) while preserving the "| OfferDime" brand suffix.
 */
function seo_truncate_title(string $title, string $brand = 'OfferDime', int $maxLen = 68): string
{
    $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($title)));
    if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxLen) {
        return $clean;
    }

    $suffix = ' | ' . $brand;
    if (str_ends_with($clean, $suffix)) {
        $mainMax = max(20, $maxLen - mb_strlen($suffix, 'UTF-8'));
        $main = mb_substr($clean, 0, mb_strlen($clean, 'UTF-8') - mb_strlen($suffix, 'UTF-8'), 'UTF-8');
        $trimmedMain = seo_truncate_text($main, $mainMax);
        return rtrim($trimmedMain, '…') . $suffix;
    }

    return seo_truncate_text($clean, $maxLen);
}

/**
 * Build a clean canonical URL rooted at BASE_URL, stripping tracking & filter query params.
 */
function seo_clean_canonical(?string $explicitUrl = null): string
{
    if ($explicitUrl !== null && trim($explicitUrl) !== '') {
        $raw = trim($explicitUrl);
    } else {
        $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $pathOnly = (string) (parse_url($reqUri, PHP_URL_PATH) ?? '/');
        $raw = rtrim(BASE_URL, '/') . '/' . ltrim($pathOnly, '/');
        $rawQuery = (string) (parse_url($reqUri, PHP_URL_QUERY) ?? '');
        if ($rawQuery !== '') {
            parse_str($rawQuery, $qParams);
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'ref', 'sort', 'csort', 'auth', 'filter', 'next'] as $stripKey) {
                unset($qParams[$stripKey]);
            }
            if (!empty($qParams['tab']) && $qParams['tab'] === 'hot') {
                unset($qParams['tab']);
            }
            if (!empty($qParams['page']) && (int) $qParams['page'] <= 1) {
                unset($qParams['page']);
            }
            if (!empty($qParams)) {
                $raw .= '?' . http_build_query($qParams);
            }
        }
    }

    $parts = parse_url($raw);
    if ($parts === false || empty($parts['host'])) {
        return url('');
    }

    $baseParts = parse_url(BASE_URL);
    $scheme = $baseParts['scheme'] ?? ($parts['scheme'] ?? 'https');
    $host = $baseParts['host'] ?? $parts['host'];
    $port = isset($baseParts['port']) ? ':' . (int) $baseParts['port'] : '';
    $path = $parts['path'] ?? '/';
    $cleanQ = '';
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $p);
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'ref', 'sort', 'csort', 'auth', 'filter', 'next'] as $stripKey) {
            unset($p[$stripKey]);
        }
        if (!empty($p)) {
            $cleanQ = '?' . http_build_query($p);
        }
    }

    return $scheme . '://' . $host . $port . $path . $cleanQ;
}

/**
 * Render centralized <title>, meta description, robots, canonical, OpenGraph (en_IN), Twitter Card,
 * and JSON-LD structured data tags inside <head>.
 *
 * @param array<string, mixed> $meta
 */
function render_seo_head(array $meta): string
{
    $siteName = trim((string) ($meta['site_name'] ?? setting('site_name', 'OfferDime')));
    $rawTitle = trim((string) ($meta['title'] ?? $siteName));
    $title = !empty($meta['keep_full_title']) ? $rawTitle : seo_truncate_title($rawTitle, $siteName, 64);

    $rawDesc = trim((string) ($meta['description'] ?? ''));
    $ogLocale = trim((string) ($meta['og_locale'] ?? 'en_IN')) ?: 'en_IN';
    $isUsMeta = ($ogLocale === 'en_US');
    if ($rawDesc === '') {
        $rawDesc = $isUsMeta
            ? "Discover today's best US deals, promo codes, lightning price drops & verified discounts across Amazon, Walmart, Target & Best Buy on {$siteName}."
            : "Discover today's best online shopping deals, loot offers, price drops & verified coupon codes across Amazon, Flipkart, Myntra & Top Indian Brands on {$siteName}.";
    }
    $description = seo_truncate_text($rawDesc, 155);

    $currentScript = basename((string) ($_SERVER['PHP_SELF'] ?? 'index.php'));
    $privateScripts = ['search.php', 'post-deal.php', 'deal-edit.php', 'profile.php', 'bookmarks.php', 'deal-alerts.php', 'account-settings.php', 'gift-store.php', '404.php'];

    $robots = trim((string) ($meta['robots'] ?? ''));
    if ($robots === '') {
        if (!empty($meta['noindex'])) {
            $robots = 'noindex, nofollow';
        } elseif (in_array($currentScript, $privateScripts, true)) {
            $robots = ($currentScript === '404.php') ? 'noindex, nofollow' : 'noindex, follow';
        } else {
            $robots = 'index, follow, max-image-preview:large';
        }
    }

    $canonical = seo_clean_canonical(isset($meta['canonical']) ? (string) $meta['canonical'] : null);
    $ogType = trim((string) ($meta['og_type'] ?? 'website')) ?: 'website';
    $ogUrl = trim((string) ($meta['og_url'] ?? '')) ?: $canonical;
    $ogImage = trim((string) ($meta['og_image'] ?? '')) ?: url('assets/img/logo.png');
    $hreflangList = is_array($meta['hreflang'] ?? null) ? $meta['hreflang'] : [];
    $jsonLdRaw = $meta['json_ld'] ?? [];

    $out = [];
    $out[] = '<title>' . e($title) . '</title>';
    $out[] = '<meta name="robots" content="' . e($robots) . '">';
    $out[] = '<meta name="description" content="' . e($description) . '">';
    if (!str_starts_with($robots, 'noindex') && $canonical !== '') {
        $out[] = '<link rel="canonical" href="' . e($canonical) . '">';
    } elseif ($currentScript === 'search.php' && $canonical !== '') {
        $out[] = '<link rel="canonical" href="' . e(geo_region_url('search')) . '">';
    }

    if (!str_starts_with($robots, 'noindex') && !empty($hreflangList)) {
        foreach ($hreflangList as $hlCode => $hlHref) {
            if (is_string($hlCode) && is_string($hlHref) && $hlHref !== '') {
                $out[] = '<link rel="alternate" hreflang="' . e($hlCode) . '" href="' . e($hlHref) . '">';
            }
        }
    }

    // OpenGraph (en_IN / en_US)
    $out[] = '<meta property="og:locale" content="' . e($ogLocale) . '">';
    $out[] = '<meta property="og:locale:alternate" content="' . ($isUsMeta ? 'en_IN' : 'en_US') . '">';
    $out[] = '<meta property="og:type" content="' . e($ogType) . '">';
    $out[] = '<meta property="og:site_name" content="' . e($siteName) . '">';
    $out[] = '<meta property="og:title" content="' . e($title) . '">';
    $out[] = '<meta property="og:description" content="' . e($description) . '">';
    $out[] = '<meta property="og:url" content="' . e($ogUrl) . '">';
    if ($ogImage !== '') {
        $out[] = '<meta property="og:image" content="' . e($ogImage) . '">';
    }

    // Twitter Card
    $out[] = '<meta name="twitter:card" content="summary_large_image">';
    $out[] = '<meta name="twitter:title" content="' . e($title) . '">';
    $out[] = '<meta name="twitter:description" content="' . e($description) . '">';
    if ($ogImage !== '') {
        $out[] = '<meta name="twitter:image" content="' . e($ogImage) . '">';
    }

    // JSON-LD Structured Data
    if (!empty($jsonLdRaw) && is_array($jsonLdRaw)) {
        $schemaList = array_key_exists('@context', $jsonLdRaw) ? [$jsonLdRaw] : $jsonLdRaw;
        foreach ($schemaList as $schemaItem) {
            if (!is_array($schemaItem) || empty($schemaItem)) {
                continue;
            }
            $jsonStr = json_encode(
                $schemaItem,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
            );
            if (is_string($jsonStr) && $jsonStr !== '') {
                $out[] = '<script type="application/ld+json">' . $jsonStr . '</script>';
            }
        }
    }

    return implode("\n    ", $out);
}

/**
 * Build Schema.org Organization JSON-LD for OfferDime.
 *
 * @return array<string, mixed>
 */
function seo_organization_schema(string $siteName): array
{
    return [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => $siteName,
        'url'      => url(''),
        'logo'     => [
            '@type' => 'ImageObject',
            'url'   => url('assets/img/logo.png'),
        ],
    ];
}

/**
 * Build a Schema.org BreadcrumbList JSON-LD array.
 *
 * @param array<int, array{name: string, url?: string}> $items
 * @return array<string, mixed>
 */
function seo_breadcrumb_schema(array $items): array
{
    $list = [];
    $pos = 1;
    foreach ($items as $item) {
        $name = trim((string) ($item['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $entry = [
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => $name,
        ];
        if (!empty($item['url'])) {
            $entry['item'] = (string) $item['url'];
        }
        $list[] = $entry;
    }

    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $list,
    ];
}

/**
 * Build standard hreflang pairs (en-in, en-us, x-default) for paired India & US pages.
 *
 * @return array<string, string>
 */
function seo_hreflang_pairs(string $relativePath = ''): array
{
    $clean = ltrim($relativePath, '/');
    $inUrl = $clean === '' ? url('') : url($clean);
    $usUrl = $clean === '' ? url('us/') : url('us/' . $clean);

    return [
        'en-in'     => $inUrl,
        'en-us'     => $usUrl,
        'x-default' => $inUrl,
    ];
}

/**
 * Build a Schema.org WebSite + SearchAction JSON-LD array for the homepage (IN or US).
 *
 * @return array<string, mixed>
 */
function seo_website_schema(string $siteName, string $country = 'IN'): array
{
    $isUs = strtoupper(trim($country)) === 'US';
    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'WebSite',
        'name'            => $siteName,
        'url'             => $isUs ? url('us/') : url(''),
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => [
                '@type'       => 'EntryPoint',
                'urlTemplate' => ($isUs ? url('us/search') : url('search')) . '?q={search_term_string}',
            ],
            'query-input' => 'required name=search_term_string',
        ],
    ];
}

/**
 * Build a Schema.org ItemList JSON-LD array for store, category, homepage, or landing pages.
 *
 * @param array<int, array<string, mixed>> $deals
 * @return array<string, mixed>
 */
function seo_itemlist_schema(array $deals, string $listName): array
{
    $items = [];
    $pos = 1;
    foreach (array_slice($deals, 0, 12) as $d) {
        if (empty($d['slug']) || empty($d['title'])) {
            continue;
        }
        $dCountry = strtoupper(trim((string) ($d['country'] ?? 'IN'))) === 'US' ? 'US' : 'IN';
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $pos++,
            'name'     => (string) $d['title'],
            'url'      => deal_url((string) $d['slug'], $dCountry),
        ];
    }

    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'ItemList',
        'name'            => $listName,
        'numberOfItems'   => count($items),
        'itemListElement' => $items,
    ];
}

/**
 * Build dynamic SEO title for a deal page matching high-CTR regional US ($) or India (₹) formulas.
 */
function seo_deal_title(array $deal, string $siteName = 'OfferDime', bool $expired = false): string
{
    $rawTitle = trim((string) ($deal['title'] ?? 'Online Deal'));
    $storeName = trim((string) ($deal['store_name'] ?? 'Store'));
    $country = geo_normalize_country($deal['country'] ?? 'IN');
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($country))));
    $isUs = ($country === 'US' || $currency === 'USD');
    $price = ($deal['price'] !== null && $deal['price'] !== '') ? (float) $deal['price'] : null;
    $mrp = ($deal['mrp'] !== null && $deal['mrp'] !== '') ? (float) $deal['mrp'] : null;
    $expiredTag = $expired ? ' [Expired]' : '';

    if ($isUs) {
        if ($price !== null && $price > 0) {
            $priceFmt = format_deal_price($price, 'USD', false);
            if ($mrp !== null && $mrp > $price) {
                $pct = (int) round((($mrp - $price) / $mrp) * 100);
                $mrpFmt = format_deal_price($mrp, 'USD', false);
                return "{$rawTitle} for {$priceFmt} (Reg. {$mrpFmt}, Save {$pct}%) at {$storeName}{$expiredTag} | {$siteName}";
            }
            return "{$rawTitle} for {$priceFmt} at {$storeName}{$expiredTag} | {$siteName}";
        }
        return "{$rawTitle} ({$storeName} Promo & Offer){$expiredTag} | {$siteName}";
    }

    if ($price !== null && $price > 0) {
        $priceFmt = format_rupees($price);
        if ($mrp !== null && $mrp > $price) {
            $pct = (int) round((($mrp - $price) / $mrp) * 100);
            $mrpFmt = format_rupees($mrp);
            return "{$rawTitle} at ₹{$priceFmt} ({$pct}% Off, MRP ₹{$mrpFmt}) - {$storeName}{$expiredTag} | {$siteName}";
        }
        return "{$rawTitle} at ₹{$priceFmt} - {$storeName} Deal{$expiredTag} | {$siteName}";
    }

    return "{$rawTitle} ({$storeName} Offer) - Details & Coupon{$expiredTag} | {$siteName}";
}

/**
 * Build Schema.org Product + Regional Offer (INR / USD) JSON-LD for deal detail pages.
 *
 * @param array<int, array<string, mixed>> $dealImages
 * @return array<string, mixed>
 */
function seo_product_schema(array $deal, array $dealImages, string $canonicalUrl, string $description, bool $expired): array
{
    $schema = [
        '@context'    => 'https://schema.org',
        '@type'       => 'Product',
        'name'        => (string) ($deal['title'] ?? ''),
        'description' => $description,
        'url'         => $canonicalUrl,
    ];

    if (!empty($dealImages)) {
        $schema['image'] = array_values(array_map(static fn (array $img): string => url((string) $img['image_path']), $dealImages));
    } elseif (!empty($deal['image'])) {
        $schema['image'] = [url((string) $deal['image'])];
    }

    if (!empty($deal['store_name'])) {
        $schema['brand'] = [
            '@type' => 'Brand',
            'name'  => (string) $deal['store_name'],
        ];
    }

    $hasNumericPrice = ($deal['price'] !== null && $deal['price'] !== '' && is_numeric($deal['price']));
    $offerPrice = $hasNumericPrice ? number_format(max(0, (float) $deal['price']), 2, '.', '') : '0.00';
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($deal['country'] ?? 'IN')))) === 'USD' ? 'USD' : 'INR';

    $offer = [
        '@type'         => 'Offer',
        'priceCurrency' => $currency,
        'price'         => $offerPrice,
        'availability'  => $expired ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
        'url'           => $canonicalUrl,
    ];
    if (!empty($deal['expires_at'])) {
        $expTs = strtotime((string) $deal['expires_at']);
        if ($expTs !== false) {
            $offer['priceValidUntil'] = date('Y-m-d', $expTs);
        }
    }
    $schema['offers'] = $offer;

    return $schema;
}

/**
 * Generate a unique 45-75 word regional buyer summary paragraph (US USD vs India INR).
 */
function seo_deal_summary_text(array $deal, string $siteName = 'OfferDime'): string
{
    $country = geo_normalize_country($deal['country'] ?? 'IN');
    $currency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($country))));
    $isUs = ($country === 'US' || $currency === 'USD');

    $title = trim((string) ($deal['title'] ?? 'this product'));
    $storeName = trim((string) ($deal['store_name'] ?? ($isUs ? 'this US retailer' : 'this Indian retailer')));
    $catName = trim((string) ($deal['category_name'] ?? 'shopping'));
    $price = ($deal['price'] !== null && $deal['price'] !== '') ? (float) $deal['price'] : null;
    $mrp = ($deal['mrp'] !== null && $deal['mrp'] !== '') ? (float) $deal['mrp'] : null;
    $coupon = trim((string) ($deal['coupon_code'] ?? ''));

    if ($isUs) {
        if ($price !== null && $price <= 0) {
            $savingsClause = "is available as a verified special promotion at {$storeName}";
        } elseif ($price !== null && $mrp !== null && $mrp > $price) {
            $saved = $mrp - $price;
            $pct = (int) round(($saved / $mrp) * 100);
            $savingsClause = "is marked down at {$storeName} to " . format_deal_price($price, 'USD', false) . ' (Reg. ' . format_deal_price($mrp, 'USD', false) . ", Save " . format_deal_price($saved, 'USD', false) . " / {$pct}% off)";
        } elseif ($price !== null && $price > 0) {
            $savingsClause = "is currently live at {$storeName} for " . format_deal_price($price, 'USD', false);
        } else {
            $savingsClause = "is live at {$storeName} with limited-time promotional savings";
        }

        $checkoutTip = $coupon !== ''
            ? " Enter promo code {$coupon} during checkout and check eligible credit card cashback, Prime shipping, or store rewards."
            : " Check {$storeName} cart rebates, store pickup availability, and cashback rewards before checkout.";

        return "Looking for a verified {$catName} deal in the United States? {$title} {$savingsClause}.{$checkoutTip} Tracked daily on {$siteName} while supplies last.";
    }

    if ($price !== null && $price <= 0) {
        $savingsClause = "is available as a verified special offer on {$storeName}";
    } elseif ($price !== null && $mrp !== null && $mrp > $price) {
        $saved = $mrp - $price;
        $pct = (int) round(($saved / $mrp) * 100);
        $savingsClause = "is currently discounted on {$storeName} to ₹" . format_rupees($price) . " against its regular MRP of ₹" . format_rupees($mrp) . ", helping shoppers save flat ₹" . format_rupees($saved) . " ({$pct}% off)";
    } elseif ($price !== null && $price > 0) {
        $savingsClause = "is currently live on {$storeName} at an offer price of ₹" . format_rupees($price);
    } else {
        $savingsClause = "is live on {$storeName} with limited-time promotional savings";
    }

    $checkoutTip = $coupon !== ''
        ? " Apply coupon code {$coupon} at checkout and check eligible SBI, HDFC, ICICI, Axis Bank cards or UPI cashback offers for extra savings."
        : " Look for additional SBI, HDFC, ICICI, or Axis Bank card instant discounts and UPI cashback offers during {$storeName} checkout.";

    return "Looking for a verified {$catName} deal in India? {$title} {$savingsClause}.{$checkoutTip} Tracked daily by the {$siteName} community before stock runs out or prices revert.";
}

/**
 * Generate a concise SEO buying & coupon guide paragraph for Store pages (IN or US).
 */
function seo_store_guide_text(array $store, int $totalDeals, string $siteName = 'OfferDime', string $country = 'IN'): string
{
    $storeName = trim((string) ($store['name'] ?? 'Store'));
    $monthYear = date('F Y');
    $countTxt = $totalDeals > 0 ? "{$totalDeals} active offers & price drops" : 'the latest verified offers';

    if (geo_normalize_country($country) === 'US') {
        return "Save more at {$storeName} USA in {$monthYear} with {$countTxt} curated on {$siteName}. Combine verified {$storeName} promo codes, Rollbacks, and limited-time Markdown deals before stock sells out.";
    }

    return "Save more on {$storeName} India in {$monthYear} with {$countTxt} curated on {$siteName}. Combine verified {$storeName} promo codes with instant HDFC, ICICI, SBI, and Axis Bank card discounts or UPI cashback before limited-time stocks sell out.";
}

/**
 * Generate store-specific FAQ pairs for Store landing pages & FAQPage schema (IN or US).
 *
 * @return array<int, array{q: string, a: string}>
 */
function seo_store_faqs(array $store, string $siteName = 'OfferDime', string $country = 'IN'): array
{
    $storeName = trim((string) ($store['name'] ?? 'Store'));
    $domain = trim((string) ($store['domain'] ?? ''));

    if (geo_normalize_country($country) === 'US') {
        return [
            [
                'q' => "How do I save extra at {$storeName} US today?",
                'a' => "Check verified {$storeName} deals and promo codes on {$siteName}, and stack digital store coupons or credit card rewards at checkout on {$domain}.",
            ],
            [
                'q' => "Are {$storeName} promo codes and markdowns verified?",
                'a' => "Yes. Every {$storeName} deal undergoes merchant link verification and community Working / Not Working voting so US shoppers see active discounts.",
            ],
            [
                'q' => "What happens when a {$storeName} US deal expires?",
                'a' => "Expired offers stay accessible with a clear Expired notice while {$siteName} displays active {$storeName} alternatives right below.",
            ],
        ];
    }

    return [
        [
            'q' => "How to get extra bank & UPI discount on {$storeName} India?",
            'a' => "Check active {$storeName} deals listed on {$siteName} and apply eligible HDFC, ICICI, SBI, or Axis Bank credit/debit card instant discounts or UPI cashback at checkout on {$domain}.",
        ],
        [
            'q' => "Are {$storeName} coupon codes and deals on {$siteName} verified?",
            'a' => "Yes. Every {$storeName} deal undergoes automated merchant link checks and community Working / Not Working voting so Indian shoppers see genuine savings.",
        ],
        [
            'q' => "How frequently are {$storeName} loot deals and offers updated?",
            'a' => "{$storeName} offers, flash sale drops, and promo codes are synced continuously throughout the day to surface active price drops quickly.",
        ],
        [
            'q' => "What should I do if a {$storeName} deal shows expired?",
            'a' => "When an offer expires, {$siteName} keeps the page live with similar active {$storeName} and category alternatives right below so you can grab the next best price.",
        ],
    ];
}

/**
 * Generate a concise buying guide paragraph for Category pages (IN or US).
 */
function seo_category_guide_text(array $category, int $totalDeals, string $siteName = 'OfferDime', string $country = 'IN'): string
{
    $catName = trim((string) ($category['name'] ?? 'Deals'));
    $monthYear = date('F Y');
    $countNote = $totalDeals > 0 ? "{$totalDeals} community-vetted {$catName} offers" : "latest {$catName} offers";

    if (geo_normalize_country($country) === 'US') {
        return "Compare {$countNote} in the US for {$monthYear} across Amazon.com, Walmart, Target, Best Buy, and Costco on {$siteName}. Track daily markdowns, $ savings, and verified promo codes in one feed.";
    }

    return "Compare {$countNote} in India for {$monthYear} across Amazon India, Flipkart, Myntra, Ajio, and leading Indian brands on {$siteName}. Spot genuine ₹ price drops, bank card offers, and working coupon codes in one clean feed.";
}

/**
 * Generate category-specific regional FAQs & FAQPage schema.
 *
 * @return array<int, array{q: string, a: string}>
 */
function seo_category_faqs(array $category, string $siteName = 'OfferDime', string $country = 'IN'): array
{
    $catName = trim((string) ($category['name'] ?? 'Deals'));

    if (geo_normalize_country($country) === 'US') {
        return [
            [
                'q' => "Where can I find the best {$catName} deals in the US today?",
                'a' => "{$siteName} curates live {$catName} price drops, Rollbacks, clearance steals, and coupon codes from Amazon US, Walmart, Target, Best Buy, and major US retailers.",
            ],
            [
                'q' => "How often are {$catName} US prices updated?",
                'a' => "Our automated deal feed refreshes multiple times daily so expired markdowns are flagged quickly and fresh price drops rise to the top.",
            ],
            [
                'q' => "Are expired {$catName} deals deleted?",
                'a' => "Expired deals are marked clearly while {$siteName} automatically recommends live {$catName} alternatives at similar prices.",
            ],
        ];
    }

    return [
        [
            'q' => "Where can I find the best {$catName} deals in India today?",
            'a' => "{$siteName} aggregates live {$catName} price drops, flash discounts, and promo codes from Amazon India, Flipkart, Myntra, Ajio, and 100+ Top Indian Brands.",
        ],
        [
            'q' => "How do I save extra on {$catName} purchases with Indian bank cards?",
            'a' => "Most festive and weekend {$catName} offers stack with 10% instant bank discounts on SBI, HDFC, ICICI, or Axis Bank cards as well as No-Cost EMI and UPI rewards.",
        ],
        [
            'q' => "Are expired {$catName} deals removed or replaced?",
            'a' => "Expired deals are clearly marked with an Expired banner while {$siteName} immediately recommends active {$catName} alternatives at similar budgets.",
        ],
    ];
}

/**
 * Build a Schema.org FAQPage JSON-LD array from Q&A pairs.
 *
 * @param array<int, array{q: string, a: string}> $faqs
 * @return array<string, mixed>
 */
function seo_faq_schema(array $faqs): array
{
    $entities = [];
    foreach ($faqs as $faq) {
        $entities[] = [
            '@type'          => 'Question',
            'name'           => $faq['q'],
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text'  => $faq['a'],
            ],
        ];
    }

    return [
        '@context'   => 'https://schema.org',
        '@type'      => 'FAQPage',
        'mainEntity' => $entities,
    ];
}

/**
 * Evergreen programmatic landing pages for both India (INR ₹) and US (USD $).
 * URLs stay completely year-free while titles & H1s update dynamically with current year/month.
 *
 * @return array{combos: array<string, array<string, mixed>>, sales: array<string, array<string, mixed>>}
 */
function seo_programmatic_hubs(string $country = 'IN'): array
{
    $curYear = date('Y');
    $curMonthYear = date('F Y');

    if (geo_normalize_country($country) === 'US') {
        return [
            'combos' => [
                'under-10' => [
                    'title'     => "Best Deals Under $10 in the US ({$curMonthYear})",
                    'h1'        => 'Best US Deals & Stocking Stuffers Under $10',
                    'desc'      => "Shop verified US deals, household finds & everyday steals under $10 across Amazon, Walmart, Target & Dollar Deals in {$curMonthYear}.",
                    'max_price' => 10,
                ],
                'under-25' => [
                    'title'     => "Best Deals Under $25 in the US ({$curMonthYear})",
                    'h1'        => 'Best US Gadgets, Gifts & Steals Under $25',
                    'desc'      => "Discover top-rated US deals under $25 on electronics, accessories, beauty & home essentials curated daily on OfferDime.",
                    'max_price' => 25,
                ],
                'under-50' => [
                    'title'     => "Best Tech & Home Deals Under $50 ({$curMonthYear})",
                    'h1'        => 'Best Tech, Kitchen & Apparel Deals Under $50',
                    'desc'      => "Explore verified markdowns under $50 across Amazon US, Walmart, Target, Best Buy & Costco in {$curMonthYear}.",
                    'max_price' => 50,
                ],
                'under-100' => [
                    'title'     => "Best Electronics Under $100 in the US ({$curMonthYear})",
                    'h1'        => 'Best Electronics, Audio & Gear Under $100',
                    'desc'      => "Save on headphones, smart home gear, laptops & gaming peripherals under $100 across leading US retailers.",
                    'max_price' => 100,
                ],
                'amazon-us-electronics' => [
                    'title'      => "Amazon US Electronics Deals & Promo Codes ({$curMonthYear})",
                    'h1'         => 'Amazon US Electronics & Tech Deals',
                    'desc'       => 'Track the latest Amazon.com electronics Lightning Deals, Apple/Samsung markdowns, and clipped coupon offers.',
                    'store_slug' => 'amazon-us',
                    'cat_slug'   => 'electronics',
                ],
                'walmart-electronics' => [
                    'title'      => "Walmart Electronics Rollbacks & Deals ({$curMonthYear})",
                    'h1'         => 'Walmart Electronics Rollbacks & Clearance Deals',
                    'desc'       => 'Browse verified Walmart TV, laptop, gaming, and smart home Rollbacks curated daily.',
                    'store_slug' => 'walmart',
                    'cat_slug'   => 'electronics',
                ],
                'best-buy-laptops' => [
                    'title'      => "Best Buy Laptop Deals & Daily Drops ({$curMonthYear})",
                    'h1'         => 'Best Buy Laptop, MacBook & PC Deals',
                    'desc'       => 'Find Best Buy Deal of the Day discounts on Windows notebooks, MacBooks, and student laptops.',
                    'store_slug' => 'best-buy',
                    'cat_slug'   => 'electronics',
                    'keyword'    => 'laptop',
                ],
                'target-home' => [
                    'title'      => "Target Home & Kitchen Circle Deals ({$curMonthYear})",
                    'h1'         => 'Target Home, Kitchen & Appliance Deals',
                    'desc'       => 'Shop Target Circle offers, home decor markdowns, and kitchen appliance steals updated daily.',
                    'store_slug' => 'target',
                    'cat_slug'   => 'home-appliances',
                ],
            ],
            'sales' => [
                'black-friday-deals' => [
                    'title' => "Best Black Friday {$curYear} Deals, Doorbusters & Promo Codes (US)",
                    'h1'    => "Black Friday {$curYear} US Deals & Doorbusters",
                    'desc'  => "Shop top Black Friday {$curYear} US doorbusters across Amazon, Walmart, Target, Best Buy & Costco updated live.",
                ],
                'cyber-monday-deals' => [
                    'title' => "Cyber Monday {$curYear} Tech, Laptop & Online Deals (US)",
                    'h1'    => "Cyber Monday {$curYear} Best US Tech Deals",
                    'desc'  => "Track verified Cyber Monday {$curYear} laptop, TV, headphones, and online-only promo code savings across US stores.",
                ],
                'amazon-prime-day-deals' => [
                    'title'      => "Amazon Prime Day {$curYear} US Deals & Lightning Discounts",
                    'h1'         => "Amazon Prime Day {$curYear} Top US Deals",
                    'desc'       => "Compare the best Amazon Prime Day {$curYear} US electronics, smart home, and Apple markdowns updated live.",
                    'store_slug' => 'amazon-us',
                ],
                'labor-day-sales' => [
                    'title' => "Labor Day {$curYear} US Mattress, Home & Appliance Sales",
                    'h1'    => "Labor Day {$curYear} Best US Sales",
                    'desc'  => "Discover Labor Day {$curYear} clearance deals on appliances, patio furniture, tech & apparel across top US stores.",
                ],
                'back-to-school-deals' => [
                    'title' => "Back to School {$curYear} Student Laptop & Supply Deals (US)",
                    'h1'    => "Back to School {$curYear} US Tech & Dorm Deals",
                    'desc'  => "Save on student laptops, dorm essentials, backpacks & tablets with Back to School {$curYear} US offers.",
                ],
                'christmas-gift-deals' => [
                    'title' => "Christmas {$curYear} Gift Deals & Holiday Steals (US)",
                    'h1'    => "Christmas {$curYear} Holiday Gift Deals (US)",
                    'desc'  => "Browse trending Christmas {$curYear} gift markdowns, toy deals & stocking stuffers across Walmart, Amazon, and Target.",
                ],
            ],
        ];
    }

    return [
        'combos' => [
            'under-499' => [
                'title'     => "Best Deals Under ₹499 in India ({$curMonthYear})",
                'h1'        => 'Best Online Deals & Loot Offers Under ₹499',
                'desc'      => "Shop verified budget deals and daily essentials under ₹499 across Amazon India, Flipkart, Meesho, Ajio & Myntra in {$curMonthYear}.",
                'max_price' => 499,
            ],
            'under-999' => [
                'title'     => "Best Deals & Gadgets Under ₹999 in India ({$curMonthYear})",
                'h1'        => 'Best Deals, Gadgets & Fashion Under ₹999',
                'desc'      => "Discover top-rated ₹999 store deals, earbuds, apparel & accessories from Amazon, Flipkart, boAt & Noise in {$curMonthYear}.",
                'max_price' => 999,
            ],
            'under-1999' => [
                'title'     => "Best Electronics & Fashion Deals Under ₹1,999 ({$curMonthYear})",
                'h1'        => 'Top Offers & Price Drops Under ₹1,999',
                'desc'      => "Explore verified electronics, footwear, smartwatches & beauty deals under ₹1,999 across Top 100 Indian Brands.",
                'max_price' => 1999,
            ],
            'under-4999' => [
                'title'     => "Best Value Deals Under ₹4,999 in India ({$curMonthYear})",
                'h1'        => 'Best Electronics & Home Deals Under ₹4,999',
                'desc'      => "Grab top discounts on home appliances, audio gear, watches & lifestyle essentials under ₹4,999 on OfferDime.",
                'max_price' => 4999,
            ],
            'amazon-mobiles' => [
                'title'      => "Amazon India Mobile Deals & Offers ({$curMonthYear})",
                'h1'         => 'Amazon India Mobile Deals & Smartphone Offers',
                'desc'       => 'Find the latest Amazon India smartphone price drops, 5G mobile offers, SBI/ICICI bank discounts, and exchange deals updated daily.',
                'store_slug' => 'amazon',
                'cat_slug'   => 'mobiles',
            ],
            'flipkart-laptops' => [
                'title'      => "Flipkart Laptop Deals & Offers ({$curMonthYear})",
                'h1'         => 'Flipkart Laptop & Electronics Deals',
                'desc'       => 'Browse verified Flipkart laptop offers, student & gaming notebook discounts with instant Axis/ICICI bank card savings.',
                'store_slug' => 'flipkart',
                'cat_slug'   => 'electronics',
                'keyword'    => 'laptop',
            ],
            'myntra-shoes' => [
                'title'      => "Myntra Shoes & Sneakers Deals ({$curMonthYear})",
                'h1'         => 'Myntra Shoes, Sneakers & Footwear Offers',
                'desc'       => 'Shop Myntra footwear discounts, Puma/Adidas/Nike running shoe offers, and coupon codes curated by OfferDime.',
                'store_slug' => 'myntra',
                'cat_slug'   => 'fashion',
                'keyword'    => 'shoe',
            ],
            'earbuds-under-999' => [
                'title'     => "Best TWS Earbuds Under ₹999 in India ({$curMonthYear})",
                'h1'        => 'Best Wireless Earbuds Under ₹999',
                'desc'      => 'Compare the best Bluetooth earbuds and TWS deals under ₹999 from Amazon, Flipkart, boAt, Realme, and Noise.',
                'cat_slug'  => 'electronics',
                'max_price' => 999,
                'keyword'   => 'earbud',
            ],
            'smartphones-under-15000' => [
                'title'     => "Best 5G Smartphones Under ₹15,000 ({$curMonthYear})",
                'h1'        => 'Best 5G Smartphones Under ₹15,000 in India',
                'desc'      => 'Discover top-rated 5G smartphones under ₹15,000 across Amazon India, Flipkart, Samsung, Realme, and Xiaomi.',
                'cat_slug'  => 'mobiles',
                'max_price' => 15000,
            ],
        ],
        'sales' => [
            'amazon-great-indian-festival' => [
                'title'      => "Amazon Great Indian Festival {$curYear} Deals & Bank Offers",
                'h1'         => "Amazon Great Indian Festival {$curYear} Live Deals",
                'desc'       => "Track Amazon Great Indian Festival {$curYear} loot deals, lightning price drops, and SBI/ICICI bank card offers in real time.",
                'store_slug' => 'amazon',
            ],
            'flipkart-big-billion-days' => [
                'title'      => "Flipkart Big Billion Days {$curYear} Deals & Price Drops",
                'h1'         => "Flipkart Big Billion Days {$curYear} Best Deals",
                'desc'       => "Grab verified Flipkart Big Billion Days {$curYear} smartphone, laptop, and fashion offers with Axis & ICICI card discounts.",
                'store_slug' => 'flipkart',
            ],
            'myntra-end-of-reason-sale' => [
                'title'      => "Myntra End of Reason Sale {$curYear} (EORS) Deals & Coupons",
                'h1'         => "Myntra End of Reason Sale {$curYear} Deals",
                'desc'       => "Save up to 80% during Myntra End of Reason Sale {$curYear} with curated apparel, footwear, and beauty coupon codes.",
                'store_slug' => 'myntra',
            ],
            'ajio-big-bold-sale' => [
                'title'      => "Ajio Big Bold Sale {$curYear} Offers & Coupon Codes",
                'h1'         => "Ajio Big Bold Sale {$curYear} Live Offers",
                'desc'       => "Shop the hottest Ajio Big Bold Sale {$curYear} discounts on sneakers, ethnic wear, sunglasses, and top fashion brands.",
                'store_slug' => 'ajio',
            ],
        ],
    ];
}

/**
 * Dynamically resolve either a curated hub or valid /deals/under-<price> or /deals/<store>-<category> page.
 *
 * @return array<string, mixed>|null
 */
function seo_resolve_programmatic_hub(PDO $pdo, string $slug, bool $isSaleHub = false, string $country = 'IN'): ?array
{
    $normCountry = geo_normalize_country($country);
    $isUs = ($normCountry === 'US');
    $hubs = seo_programmatic_hubs($normCountry);
    $pool = $isSaleHub ? $hubs['sales'] : $hubs['combos'];
    if (isset($pool[$slug])) {
        $entry = $pool[$slug];
        $entry['is_dynamic'] = false;
        return $entry;
    }
    if ($isSaleHub || $slug === '') {
        return null;
    }

    $curMonthYear = date('F Y');

    // Dynamic /deals/under-<amount> or /us/deals/under-<amount>
    if (preg_match('/^under-(\d{1,6})$/', $slug, $m)) {
        $amt = (int) $m[1];
        $minAmt = $isUs ? 5 : 99;
        $maxAmt = $isUs ? 5000 : 100000;
        if ($amt >= $minAmt && $amt <= $maxAmt) {
            $fmt = number_format($amt);
            if ($isUs) {
                return [
                    'title'      => "Best Online Deals Under \${$fmt} in the US ({$curMonthYear})",
                    'h1'         => "Best Verified US Deals Under \${$fmt}",
                    'desc'       => "Browse live US deals and price drops under \${$fmt} across Amazon, Walmart, Target & Best Buy on OfferDime.",
                    'max_price'  => $amt,
                    'is_dynamic' => true,
                ];
            }
            return [
                'title'      => "Best Online Deals Under ₹{$fmt} in India ({$curMonthYear})",
                'h1'         => "Best Verified Deals Under ₹{$fmt}",
                'desc'       => "Browse live Indian shopping deals and price drops priced under ₹{$fmt} across Top Brands on OfferDime.",
                'max_price'  => $amt,
                'is_dynamic' => true,
            ];
        }
    }

    // Dynamic /deals/<store-slug>-<category-slug> or /us/deals/<store-slug>-<category-slug>
    $stores = get_stores();
    $cats = get_categories();
    foreach ($cats as $cat) {
        $catSlug = (string) $cat['slug'];
        $suffix = '-' . $catSlug;
        if (str_ends_with($slug, $suffix)) {
            $storePart = substr($slug, 0, strlen($slug) - strlen($suffix));
            foreach ($stores as $st) {
                if ((string) $st['slug'] === $storePart) {
                    $stName = (string) $st['name'];
                    $catName = (string) $cat['name'];
                    $regionLabel = $isUs ? 'the US' : 'India';
                    return [
                        'title'      => "{$stName} {$catName} Deals & Coupons ({$curMonthYear})",
                        'h1'         => "{$stName} {$catName} Deals & Offers",
                        'desc'       => "Compare the latest {$stName} {$catName} offers, markdowns, and promo codes in {$regionLabel} on OfferDime.",
                        'store_slug' => $storePart,
                        'cat_slug'   => $catSlug,
                        'is_dynamic' => true,
                    ];
                }
            }
        }
    }

    return null;
}
