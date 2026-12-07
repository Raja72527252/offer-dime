<?php
require_once __DIR__ . '/includes/bootstrap.php';

http_response_code(404);
$pageTitle = 'Page Not Found (404) — ' . setting('site_name', 'OfferDime');
$metaDescription = 'The deal or page you are looking for could not be found.';

include __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="bg-white border rounded-4 p-4 p-md-5 text-center shadow-sm">
                <div class="display-3 fw-bold" style="color: var(--primary, #F95B2B); line-height: 1;">404</div>
                <h1 class="h4 fw-bold mt-2 mb-2">Oops! Page or Deal Not Found</h1>
                <p class="text-muted small mb-4">
                    The link might be broken, the deal may have been removed, or the URL was mistyped.
                </p>

                <form action="<?= e(url('search.php')) ?>" method="get" class="input-group mb-4">
                    <input type="search" name="q" class="form-control" placeholder="Search for iPhone, laptops, coupons..." aria-label="Search deals">
                    <button class="btn btn-primary-custom px-4" type="submit">Search</button>
                </form>

                <div class="d-flex justify-content-center flex-wrap gap-2">
                    <a href="<?= e(url('')) ?>" class="btn btn-primary-custom px-4">Go to Homepage</a>
                    <a href="<?= e(url('?tab=hot')) ?>" class="btn btn-outline-secondary px-4">Browse Top Brands</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
