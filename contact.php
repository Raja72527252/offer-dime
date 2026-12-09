<?php
require_once __DIR__ . '/includes/bootstrap.php';

$siteName = setting('site_name', 'DealSite');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $honeypot = trim((string) ($_POST['website'] ?? ''));
        $name     = trim((string) ($_POST['name'] ?? ''));
        $email    = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
        $subject  = trim((string) ($_POST['subject'] ?? ''));
        $message  = trim((string) ($_POST['message'] ?? ''));

        if ($honeypot !== '') {
            flash_set('success', 'Your message has been received. Thank you!');
            redirect('contact.php');
        }

        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
            $errors['name'] = 'Name must be between 2 and 80 characters.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 190) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if (mb_strlen($subject, 'UTF-8') < 3 || mb_strlen($subject, 'UTF-8') > 150) {
            $errors['subject'] = 'Subject must be between 3 and 150 characters.';
        }
        if (mb_strlen($message, 'UTF-8') < 10 || mb_strlen($message, 'UTF-8') > 3000) {
            $errors['message'] = 'Message must be at least 10 characters.';
        }

        if (empty($errors)) {
            $storageDir = __DIR__ . DIRECTORY_SEPARATOR . 'storage';
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0755, true);
            }
            $logFile = $storageDir . DIRECTORY_SEPARATOR . 'contact_messages.jsonl';
            $entry = json_encode([
                'name'       => $name,
                'email'      => $email,
                'subject'    => $subject,
                'message'    => $message,
                'ip_hash'    => hash('sha256', client_ip() . APP_SECRET),
                'created_at' => date('c'),
            ], JSON_UNESCAPED_UNICODE) . "\n";

            $saved = @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
            if ($saved === false) {
                error_log('Contact message save failed');
                $errors['form'] = 'Could not send your message. Please try again later.';
            } else {
                flash_set('success', 'Your message has been sent successfully. We will get back to you soon!');
                redirect('contact.php');
            }
        }
    }
}

$page_title = 'Contact Us | ' . $siteName;
$page_description = 'Contact the ' . $siteName . ' team using our contact form.';
$canonical_url = url('contact.php');
require_once __DIR__ . '/includes/header.php';
?>

<div class="card p-4 p-md-5 mx-auto" style="max-width: 720px;">
    <h1 class="h3 fw-bold mb-2">Contact Us</h1>
    <p class="text-muted-custom mb-3">
        Have deal feedback, an account question, or a business inquiry? Fill out the form below.
    </p>
    <?php $pageContact = seo_business_contact_info(); ?>
    <?php if ($pageContact['email'] !== '' || $pageContact['phone'] !== '' || $pageContact['address_text'] !== ''): ?>
        <div class="border rounded-3 p-3 bg-light-subtle small mb-4">
            <?php if ($pageContact['email'] !== ''): ?>
                <div class="mb-1"><strong>Email:</strong> <a href="<?= e('mailto:' . $pageContact['email']) ?>"><?= e($pageContact['email']) ?></a></div>
            <?php endif; ?>
            <?php if ($pageContact['phone'] !== '' && $pageContact['phone_href'] !== ''): ?>
                <div class="mb-1"><strong>Telephone:</strong> <a href="<?= e('tel:' . $pageContact['phone_href']) ?>"><?= e($pageContact['phone']) ?></a></div>
            <?php endif; ?>
            <?php if ($pageContact['address_text'] !== ''): ?>
                <address class="mb-0"><strong>Address:</strong> <?= e($pageContact['address_text']) ?></address>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-danger py-2 small"><?= e($errors['form']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('contact.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <!-- Spam honeypot -->
        <div class="d-none" aria-hidden="true">
            <input type="text" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label for="contactName" class="form-label small fw-semibold">Your Name</label>
                <input type="text" id="contactName" name="name"
                       class="form-control <?= !empty($errors['name']) ? 'is-invalid' : '' ?>"
                       value="<?= e(old('name')) ?>" maxlength="80">
                <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
            </div>
            <div class="col-md-6">
                <label for="contactEmail" class="form-label small fw-semibold">Email Address</label>
                <input type="email" id="contactEmail" name="email"
                       class="form-control <?= !empty($errors['email']) ? 'is-invalid' : '' ?>"
                       value="<?= e(old('email')) ?>" maxlength="190">
                <?php if (!empty($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="mb-3">
            <label for="contactSubject" class="form-label small fw-semibold">Subject</label>
            <input type="text" id="contactSubject" name="subject"
                   class="form-control <?= !empty($errors['subject']) ? 'is-invalid' : '' ?>"
                   value="<?= e(old('subject')) ?>" maxlength="150">
            <?php if (!empty($errors['subject'])): ?><div class="field-error"><?= e($errors['subject']) ?></div><?php endif; ?>
        </div>

        <div class="mb-4">
            <label for="contactMessage" class="form-label small fw-semibold">Message</label>
            <textarea id="contactMessage" name="message" rows="5" maxlength="3000"
                      class="form-control <?= !empty($errors['message']) ? 'is-invalid' : '' ?>"><?= e(old('message')) ?></textarea>
            <?php if (!empty($errors['message'])): ?><div class="field-error"><?= e($errors['message']) ?></div><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary-custom px-4 py-2">Send Message</button>
    </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
