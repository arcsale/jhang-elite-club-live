<?php
/**
 * Jhang Elite Club — Admin: vendor_edit.php
 *
 * Add or edit a vendor. When opened from a vendor request
 * (?request_id=... or prefill GET parameters), the form is
 * prefilled from that request.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_admin();

$admin = current_admin();
$pdo   = db();

$categories = vendor_categories();
$id         = (int) ($_GET['id'] ?? 0);
$requestId  = (int) ($_GET['request_id'] ?? 0);

$vendor = null;

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM vendors WHERE id = ?');
    $stmt->execute([$id]);
    $vendor = $stmt->fetch();
}

$defaults = [
    'name'             => '',
    'category'         => 'Other',
    'discount_text'    => '',
    'discount_percent' => '',
    'description'      => '',
    'address'          => '',
    'city'             => 'Jhang',
    'phone'            => '',
    'whatsapp'         => '',
    'email'            => '',
    'map_url'          => '',
    'terms'            => '',
    'valid_from'       => '',
    'valid_to'         => '',
    'is_featured'      => 0,
    'sort_order'       => 0,
    'is_active'        => 1,
    'logo_path'        => '',
];

if ($vendor !== false && $vendor !== null) {
    $defaults = array_merge($defaults, $vendor);
} elseif ($requestId > 0) {
    // Prefill from a vendor request.
    $stmt = $pdo->prepare('SELECT * FROM vendor_requests WHERE id = ?');
    $stmt->execute([$requestId]);
    $req = $stmt->fetch();

    if ($req !== false) {
        $defaults['name']        = $req['business_name'];
        $defaults['phone']       = $req['phone'] ?? '';
        $defaults['description'] = $req['message'] ?? '';

        if (in_array($req['category'], $categories, true)) {
            $defaults['category'] = $req['category'];
        }
    }
} else {
    // Prefill from plain GET parameters (link from vendor_requests.php).
    foreach (['name', 'category', 'phone', 'description'] as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $defaults[$key] = trim($_GET[$key]);
        }
    }

    if (!in_array($defaults['category'], $categories, true)) {
        $defaults['category'] = 'Other';
    }
}

$errors = [];
$values = $defaults;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $values = [
        'name'             => trim($_POST['name'] ?? ''),
        'category'         => $_POST['category'] ?? 'Other',
        'discount_text'    => trim($_POST['discount_text'] ?? ''),
        'discount_percent' => trim($_POST['discount_percent'] ?? ''),
        'description'      => trim($_POST['description'] ?? ''),
        'address'          => trim($_POST['address'] ?? ''),
        'city'             => trim($_POST['city'] ?? ''),
        'phone'            => trim($_POST['phone'] ?? ''),
        'whatsapp'         => trim($_POST['whatsapp'] ?? ''),
        'email'            => trim($_POST['email'] ?? ''),
        'map_url'          => trim($_POST['map_url'] ?? ''),
        'terms'            => trim($_POST['terms'] ?? ''),
        'valid_from'       => trim($_POST['valid_from'] ?? ''),
        'valid_to'         => trim($_POST['valid_to'] ?? ''),
        'is_featured'      => !empty($_POST['is_featured']) ? 1 : 0,
        'sort_order'       => (int) ($_POST['sort_order'] ?? 0),
        'is_active'        => !empty($_POST['is_active']) ? 1 : 0,
        'logo_path'        => $defaults['logo_path'],
    ];

    if ($values['name'] === '') {
        $errors[] = 'Vendor name is required.';
    }

    if (!in_array($values['category'], $categories, true)) {
        $errors[] = 'Please choose a valid category.';
    }

    if ($values['discount_percent'] !== '' && (preg_match('/^[0-9]+$/', $values['discount_percent']) !== 1 || (int) $values['discount_percent'] < 0 || (int) $values['discount_percent'] > 100)) {
        $errors[] = 'Discount percent must be a whole number between 0 and 100.';
    }

    if ($values['map_url'] !== '' && !filter_var($values['map_url'], FILTER_VALIDATE_URL)) {
        $errors[] = 'Please enter a valid map URL.';
    }

    if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid vendor email address.';
    }

    foreach (['valid_from', 'valid_to'] as $field) {
        if ($values[$field] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $values[$field])) {
            $errors[] = 'Please enter a valid ' . str_replace('_', ' ', $field) . ' date.';
        }
    }

    if ($values['valid_from'] !== '' && $values['valid_to'] !== '' && $values['valid_to'] < $values['valid_from']) {
        $errors[] = 'Valid To must be on or after Valid From.';
    }

    if ($errors === [] && !empty($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        try {
            $values['logo_path'] = upload_screenshot($_FILES['logo'], UPLOAD_DIR . '/vendors');
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }

    // Remove banner: clears the stored banner; the vendor card then
    // shows the first letter of the business name on navy instead.
    if ($errors === [] && !empty($_POST['remove_banner'])) {
        if ($values['logo_path'] !== '' && str_starts_with($values['logo_path'], 'uploads/')) {
            @unlink(PUBLIC_PATH . '/' . $values['logo_path']);
        }
        $values['logo_path'] = '';
    }

    if ($errors === []) {
        $fields = [
            $values['name'],
            $values['category'],
            $values['discount_text'] !== '' ? $values['discount_text'] : null,
            $values['discount_percent'] !== '' ? (int) $values['discount_percent'] : null,
            $values['description'] !== '' ? $values['description'] : null,
            $values['address'] !== '' ? $values['address'] : null,
            $values['city'] !== '' ? $values['city'] : null,
            $values['phone'] !== '' ? $values['phone'] : null,
            $values['whatsapp'] !== '' ? $values['whatsapp'] : null,
            $values['email'] !== '' ? $values['email'] : null,
            $values['map_url'] !== '' ? $values['map_url'] : null,
            $values['terms'] !== '' ? $values['terms'] : null,
            $values['valid_from'] !== '' ? $values['valid_from'] : null,
            $values['valid_to'] !== '' ? $values['valid_to'] : null,
            $values['is_featured'],
            $values['sort_order'],
            $values['is_active'],
            $values['logo_path'] !== '' ? $values['logo_path'] : null,
        ];

        if ($id > 0 && $vendor !== false && $vendor !== null) {
            $upd = $pdo->prepare(
                'UPDATE vendors SET name = ?, category = ?, discount_text = ?, discount_percent = ?,
                 description = ?, address = ?, city = ?, phone = ?, whatsapp = ?, email = ?, map_url = ?, terms = ?,
                 valid_from = ?, valid_to = ?, is_featured = ?, sort_order = ?, is_active = ?, logo_path = ?
                 WHERE id = ?'
            );
            $upd->execute([...$fields, $id]);
            log_activity((int) $admin['id'], 'vendor.updated', 'vendor', $id, ['name' => $values['name']]);
            $_SESSION['flash'] = 'Vendor updated.';
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO vendors (name, category, discount_text, discount_percent, description, address,
                 city, phone, whatsapp, email, map_url, terms, valid_from, valid_to, is_featured, sort_order, is_active, logo_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute($fields);
            $newId = (int) $pdo->lastInsertId();
            log_activity((int) $admin['id'], 'vendor.created', 'vendor', $newId, ['name' => $values['name']]);

            if ($requestId > 0) {
                $upd = $pdo->prepare("UPDATE vendor_requests SET status = 'approved' WHERE id = ?");
                $upd->execute([$requestId]);
                log_activity((int) $admin['id'], 'vendor_request.approved', 'vendor_request', $requestId);
            }

            $_SESSION['flash'] = 'Vendor created.';
        }

        redirect('/admin/vendors.php');
    }
}

$page_title = $id > 0 ? 'Edit Vendor' : 'Add Vendor';
require __DIR__ . '/../../includes/admin_header.php';
?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 760px;">
    <div class="card-body p-4">
        <?php if (!empty($values['logo_path'])): ?>
            <p><img src="/<?= e($values['logo_path']) ?>" alt="Current vendor logo" style="max-height: 120px;" class="rounded border"></p>
        <?php endif; ?>
        <form method="post" action="/admin/vendor_edit.php<?= $id > 0 ? '?id=' . $id : ($requestId > 0 ? '?request_id=' . $requestId : '') ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="form-label">Business Name *</label>
                    <input type="text" class="form-control" id="name" name="name" required maxlength="150" value="<?= e($values['name']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="category" class="form-label">Category *</label>
                    <select class="form-select" id="category" name="category">
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= e($c) ?>"<?= $values['category'] === $c ? ' selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="discount_text" class="form-label">Discount Text</label>
                    <input type="text" class="form-control" id="discount_text" name="discount_text" maxlength="255" placeholder="e.g. 15% off on all food items" value="<?= e($values['discount_text']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="discount_percent" class="form-label">Discount Percent</label>
                    <input type="number" class="form-control" id="discount_percent" name="discount_percent" min="0" max="100" value="<?= e($values['discount_percent']) ?>">
                </div>
                <div class="col-12">
                    <label for="description" class="form-label">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="3"><?= e($values['description']) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label for="address" class="form-label">Address</label>
                    <input type="text" class="form-control" id="address" name="address" maxlength="255" value="<?= e($values['address']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="city" class="form-label">City</label>
                    <input type="text" class="form-control" id="city" name="city" maxlength="100" value="<?= e($values['city']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="phone" class="form-label">Phone</label>
                    <input type="tel" class="form-control" id="phone" name="phone" maxlength="20" value="<?= e($values['phone']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="whatsapp" class="form-label">WhatsApp</label>
                    <input type="tel" class="form-control" id="whatsapp" name="whatsapp" maxlength="20" value="<?= e($values['whatsapp']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email" maxlength="150" value="<?= e($values['email']) ?>">
                    <div class="form-text">Optional. Used for the welcome email when this vendor is activated.</div>
                </div>
                <div class="col-12">
                    <label for="map_url" class="form-label">Map URL</label>
                    <input type="url" class="form-control" id="map_url" name="map_url" maxlength="255" value="<?= e($values['map_url']) ?>">
                </div>
                <div class="col-12">
                    <label for="terms" class="form-label">Terms</label>
                    <textarea class="form-control" id="terms" name="terms" rows="2"><?= e($values['terms']) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label for="valid_from" class="form-label">Valid From</label>
                    <input type="date" class="form-control" id="valid_from" name="valid_from" value="<?= e($values['valid_from']) ?>">
                </div>
                <div class="col-md-6">
                    <label for="valid_to" class="form-label">Valid To</label>
                    <input type="date" class="form-control" id="valid_to" name="valid_to" value="<?= e($values['valid_to']) ?>">
                </div>
                <div class="col-md-4">
                    <label for="sort_order" class="form-label">Sort Order</label>
                    <input type="number" class="form-control" id="sort_order" name="sort_order" value="<?= (int) $values['sort_order'] ?>">
                </div>
                <div class="col-md-8">
                    <label for="logo" class="form-label">Banner Pic</label>
                    <input type="file" class="form-control" id="logo" name="logo" accept="image/jpeg,image/png,image/webp" data-preview="#bannerPreview">
                    <div class="form-text">Optional. JPG, PNG or WebP, up to 2 MB. Shown on the vendor card. Without a banner the card shows the first letter of the business name on navy.</div>
                    <img id="bannerPreview" class="img-preview mt-2" style="display:none;" alt="Banner preview">
                    <?php if (!empty($values['logo_path'])): ?>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="remove_banner" name="remove_banner" value="1">
                            <label class="form-check-label" for="remove_banner">Remove banner</label>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_featured" name="is_featured" value="1"<?= !empty($values['is_featured']) ? ' checked' : '' ?>>
                        <label class="form-check-label" for="is_featured">Featured (show on home page)</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"<?= !empty($values['is_active']) ? ' checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active (visible on the public site)</label>
                    </div>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-gold">Save Vendor</button>
                <a href="/admin/vendors.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
