<?php
session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'admin') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

$errors = [];
$success = false;

$showAll = isset($_GET['show']) && $_GET['show'] === 'all';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ownerId = (int)($_POST['owner_id'] ?? 0);
    $action  = $_POST['action'] ?? '';

    if ($ownerId > 0 && in_array($action, ['verify', 'reject', 'pending'], true)) {
        if ($action === 'reject') {
            // Set is_verified to 2 for rejected status
            $stmt = $pdo->prepare('UPDATE owner_profiles SET is_verified = 2 WHERE user_id = :uid');
            $stmt->execute([':uid' => $ownerId]);
            $success = true;
        } else {
            $flag = ($action === 'verify') ? 1 : 0;
            $stmt = $pdo->prepare('UPDATE owner_profiles SET is_verified = :flag WHERE user_id = :uid');
            $stmt->execute([':flag' => $flag, ':uid' => $ownerId]);
            $success = true;
        }
    }
}

// Fetch owners with their profiles; default to pending/without verification unless show=all
if ($showAll) {
    $stmt = $pdo->query('
        SELECT u.id, u.name, u.email, u.created_at,
               op.full_name, op.display_name, op.profile_picture,
               op.mobile_number, op.mobile_notes, op.languages_spoken,
               op.short_bio, op.business_name, op.business_address,
               op.tin, op.dot_accreditation_no, op.business_permit_no,
               op.mayors_permit_path, op.dot_certificate_path, op.government_id_path,
               op.payout_method, op.bank_name, op.bank_account_name, op.bank_account_number,
               op.ewallet_number, op.is_verified
        FROM users u
        LEFT JOIN owner_profiles op ON op.user_id = u.id
        WHERE u.role = "owner"
        ORDER BY COALESCE(op.is_verified, 0) ASC, u.created_at DESC
    ');
} else {
    $stmt = $pdo->query('
        SELECT u.id, u.name, u.email, u.created_at,
               op.full_name, op.display_name, op.profile_picture,
               op.mobile_number, op.mobile_notes, op.languages_spoken,
               op.short_bio, op.business_name, op.business_address,
               op.tin, op.dot_accreditation_no, op.business_permit_no,
               op.mayors_permit_path, op.dot_certificate_path, op.government_id_path,
               op.payout_method, op.bank_name, op.bank_account_name, op.bank_account_number,
               op.ewallet_number, op.is_verified
        FROM users u
        LEFT JOIN owner_profiles op ON op.user_id = u.id
        WHERE u.role = "owner" AND COALESCE(op.is_verified, 0) = 0
        ORDER BY u.created_at DESC
    ');
}
$owners = $stmt->fetchAll();

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Verification | HabitaSiargao Admin</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .status-badge {
            display: inline-block;
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 600;
            line-height: 1;
            text-align: center;
            white-space: nowrap;
            vertical-align: baseline;
            border-radius: 0.25rem;
        }
        .status-verified {
            background-color: #d1fae5;
            color: #065f46;
        }
        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
        }
        .status-rejected {
            background-color: #fee2e2;
            color: #991b1b;
        }
        .document-link {
            display: block;
            margin-bottom: 0.5rem;
            color: #1e40af;
            text-decoration: none;
        }
        .document-link:hover {
            text-decoration: underline;
        }
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .btn-verify, .btn-pending {
            padding: 0.375rem 0.75rem;
            border: none;
            border-radius: 0.25rem;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-verify {
            background-color: #10b981;
            color: white;
        }
        .btn-verify:hover {
            background-color: #0d9f6e;
        }
        .btn-pending {
            background-color: #f59e0b;
            color: white;
        }
        .btn-pending:hover {
            background-color: #d97706;
        }
        .btn-reject {
            background-color: #ef4444;
            color: white;
            padding: 0.375rem 0.75rem;
            border: none;
            border-radius: 0.25rem;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            text-decoration: none;
        }
        .btn-reject:hover {
            background-color: #dc2626;
            color: white;
        }
        .owner-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 12px;
        }
        .owner-info {
            display: flex;
            align-items: center;
        }
    </style>
</head>
<body class="dashboard admin-dashboard">
<header class="main-header">
    <div class="logo">
        <img src="logo.png" alt="Habita Siargao Logo" class="logo-img">
        <div class="logo-text">
            <span class="logo-bold">HABITA</span>
            <span class="logo-light">SIARGAO</span>
        </div>
    </div>
    <nav class="main-nav">
        <div class="user-dropdown">
            <span class="user-name"><?= htmlspecialchars($_SESSION['name']) ?></span>
            <div class="dropdown-content">
                <a href="admin_owner_verification.php" style="display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-user-check"></i> Owner Verification
                </a>
                <a href="logout.php" style="display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>
</header>
<main class="dashboard-content" style="padding: 2rem;">
    <div style="margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center;">
        <h1 style="margin: 0; color: white; font-size: 1.75rem;">
            <i class="fas fa-user-check" style="margin-right: 0.5rem; color: white;"></i>
            Owner Verification
        </h1>
        <a href="dashboards/admin_dashboard.php" class="btn" style="
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    color: white;
    background-color: rgba(133, 254, 252, 0.46);
    padding: 0.5rem 1rem;
    border-radius: 6px;
    text-decoration: none;
    transition: all 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.2);
    font-weight: 500;
">
    <i class="fas fa-arrow-left"></i> Back to Dashboard
</a>
    </div>

    <?php if ($success): ?>
        <div style="background-color: #d1fae5; color: #065f46; padding: 1rem; border-radius: 0.5rem; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.75rem;">
            <i class="fas fa-check-circle"></i>
            <span>Owner status updated successfully.</span>
        </div>
    <?php endif; ?>

    <section class="panel" style="margin-top: 0;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
            <h2 style="margin: 0;">
                <i class="fas fa-clipboard-list" style="margin-right: 0.5rem; color: var(--teal);"></i>
                Review Owner Profiles
            </h2>
            <div style="font-size: 0.9rem; color: #4a5568;">
                <span>Viewing: </span>
                <?php if ($showAll): ?>
                    <strong>All owners</strong>
                    <a href="admin_owner_verification.php" style="margin-left: 0.75rem; color: var(--teal); text-decoration: none;">
                        <i class="fas fa-filter"></i> Show pending only
                    </a>
                <?php else: ?>
                    <strong>Pending / not yet verified</strong>
                    <a href="admin_owner_verification.php?show=all" style="margin-left: 0.75rem; color: var(--teal); text-decoration: none;">
                        <i class="fas fa-list"></i> Show all owners
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="table-responsive">
            <table class="data-table">
            <thead>
                <tr>
                    <th><i class="fas fa-user"></i> Owner</th>
                    <th><i class="fas fa-id-card"></i> Profile Info</th>
                    <th><i class="fas fa-building"></i> Business & Documents</th>
                    <th><i class="fas fa-wallet"></i> Payout</th>
                    <th><i class="fas fa-info-circle"></i> Status</th>
                    <th><i class="fas fa-cog"></i> Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($owners as $o): 
                $profilePic = !empty($o['profile_picture']) ? 'uploads/owners/' . $o['profile_picture'] : 'https://ui-avatars.com/api/?name=' . urlencode($o['name']) . '&background=1e40af&color=fff&size=80';
                $isVerified = !empty($o['is_verified']) && (int)$o['is_verified'] === 1;
            ?>
                <tr>
                    <td>
                        <div class="owner-info">
                            
                            <div>
                                <strong style="display: block; margin-bottom: 0.25rem;"><?= htmlspecialchars($o['name']) ?></strong>
                                <small style="color: #6b7280; display: block; margin-bottom: 0.25rem;">
                                    <i class="fas fa-envelope"></i> <?= htmlspecialchars($o['email']) ?>
                                </small>
                                <small style="color: #9ca3af; font-size: 0.8rem;">
                                    <i class="far fa-calendar-alt"></i> <?= date('M d, Y', strtotime($o['created_at'])) ?>
                                </small>
                            </div>
                        </div>
                    </td>
                    <td style="max-width:260px;">
                        <?php if (!empty($o['profile_picture'])): ?>
                            <img src="<?php echo htmlspecialchars($o['profile_picture']); ?>" alt="Profile" style="width:64px; height:64px; object-fit:cover; border-radius:50%;"><br>
                        <?php endif; ?>
                        <strong>Full name:</strong> <?php echo htmlspecialchars($o['full_name'] ?? ''); ?><br>
                        <strong>Display name:</strong> <?php echo htmlspecialchars($o['display_name'] ?? ''); ?><br>
                        <?php if (!empty($o['mobile_number'])): ?>
                            <strong>Mobile:</strong> <?php echo htmlspecialchars($o['mobile_number']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['mobile_notes'])): ?>
                            <small><?php echo htmlspecialchars($o['mobile_notes']); ?></small><br>
                        <?php endif; ?>
                        <?php if (!empty($o['languages_spoken'])): ?>
                            <strong>Languages:</strong> <?php echo htmlspecialchars($o['languages_spoken']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['short_bio'])): ?>
                            <small><?php echo nl2br(htmlspecialchars($o['short_bio'])); ?></small>
                        <?php endif; ?>
                    </td>
                    <td style="max-width:260px;">
                        <?php if (!empty($o['business_name'])): ?>
                            <strong>Business:</strong> <?php echo htmlspecialchars($o['business_name']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['business_address'])): ?>
                            <strong>Address:</strong> <?php echo htmlspecialchars($o['business_address']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['tin'])): ?>
                            <strong>TIN:</strong> <?php echo htmlspecialchars($o['tin']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['dot_accreditation_no'])): ?>
                            <strong>DOT #:</strong> <?php echo htmlspecialchars($o['dot_accreditation_no']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['business_permit_no'])): ?>
                            <strong>Permit #:</strong> <?php echo htmlspecialchars($o['business_permit_no']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['mayors_permit_path'])): ?>
                            <a href="<?php echo htmlspecialchars($o['mayors_permit_path']); ?>" target="_blank" class="document-link">Mayor's Permit</a><br>
                        <?php endif; ?>
                        <?php if (!empty($o['dot_certificate_path'])): ?>
                            <a href="<?php echo htmlspecialchars($o['dot_certificate_path']); ?>" target="_blank" class="document-link">DOT Certificate</a><br>
                        <?php endif; ?>
                        <?php if (!empty($o['government_id_path'])): ?>
                            <a href="<?php echo htmlspecialchars($o['government_id_path']); ?>" target="_blank" class="document-link">Government ID</a><br>
                        <?php endif; ?>
                    </td>
                    <td style="max-width:220px;">
                        <?php if (!empty($o['payout_method'])): ?>
                            <strong>Method:</strong> <?php echo htmlspecialchars(strtoupper($o['payout_method'])); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['bank_name'])): ?>
                            <strong>Bank:</strong> <?php echo htmlspecialchars($o['bank_name']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['bank_account_name'])): ?>
                            <strong>Acct Name:</strong> <?php echo htmlspecialchars($o['bank_account_name']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['bank_account_number'])): ?>
                            <strong>Acct #:</strong> <?php echo htmlspecialchars($o['bank_account_number']); ?><br>
                        <?php endif; ?>
                        <?php if (!empty($o['ewallet_number'])): ?>
                            <strong>GCash/Maya #:</strong> <?php echo htmlspecialchars($o['ewallet_number']); ?><br>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($isVerified): ?>
                            <span class="status-badge status-verified">
                                <i class="fas fa-check-circle"></i> Verified
                            </span>
                        <?php elseif ((int)($o['is_verified'] ?? 0) === 2): ?>
                            <span class="status-badge status-rejected">
                                <i class="fas fa-times-circle"></i> Rejected
                            </span>
                        <?php else: ?>
                            <span class="status-badge status-pending">
                                <i class="fas fa-clock"></i> Pending
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="action-buttons">
                            <form method="post" style="margin: 0;">
                                <input type="hidden" name="owner_id" value="<?= $o['id'] ?>">
                                <?php if (!$isVerified): ?>
                                    <input type="hidden" name="action" value="verify">
                                    <button type="submit" class="btn-verify">
                                        <i class="fas fa-check"></i> Verify
                                    </button>
                                <?php else: ?>
                                    <input type="hidden" name="action" value="pending">
                                    <button type="submit" class="btn-pending">
                                        <i class="fas fa-clock"></i> Set Pending
                                    </button>
                                <?php endif; ?>
                            </form>
                            <form method="post" style="margin: 0 0 0 0.5rem;">
                                <input type="hidden" name="owner_id" value="<?= $o['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="btn-reject" onclick="return confirm('Are you sure you want to reject this owner verification request?')">
                                    <i class="fas fa-times"></i> Reject
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
    </section>
</main>
</body>
</html>