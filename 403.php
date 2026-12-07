<?php
require_once __DIR__ . '/includes/bootstrap.php';

http_response_code(403);
$pageTitle = 'Access Denied';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card p-4 p-md-5 text-center">
            <div class="display-6 fw-bold text-hot mb-2">403</div>
            <h1 class="h4 fw-bold mb-2">Access Denied</h1>
            <p class="text-muted-custom mb-4">
                You do not have permission to view this page.
            </p>
            <div>
                <a href="<?= e(url('')) ?>" class="btn btn-primary-custom px-4">Back to Home</a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
