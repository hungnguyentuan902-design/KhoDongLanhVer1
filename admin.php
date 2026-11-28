<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$pdo = getPDO();

if (isset($_GET['admin_logout'])) {
    unset($_SESSION['is_kdl_admin']);
    $_SESSION['flash_success'] = 'Đã thoát phiên Admin.';
    header('Location: admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_pass'])) {
    if (hash_equals(ADMIN_ACCESS_CODE, (string)$_POST['admin_pass'])) {
        session_regenerate_id(true);
        $_SESSION['is_kdl_admin'] = true;
        $_SESSION['flash_success'] = 'Đăng nhập Admin KhoDongLanh thành công.';
    } else {
        $_SESSION['flash_error'] = 'Sai mã quản trị Admin.';
    }
    header('Location: admin.php');
    exit;
}

$isAdmin = !empty($_SESSION['is_kdl_admin']);

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_type'], $_POST['item_id'])) {
    $actionType = (string)$_POST['action_type'];
    $itemId = filter_var($_POST['item_id'], FILTER_VALIDATE_INT);

    if ($itemId !== false && $itemId > 0) {
        try {
            $pdo->beginTransaction();

            if ($actionType === 'approve_pending') {
                $sel = $pdo->prepare('SELECT id, user_id, reward FROM pending_rewards WHERE id = ? AND status = "pending_approval" FOR UPDATE');
                $sel->execute([$itemId]);
                $row = $sel->fetch();
                if ($row) {
                    $upd = $pdo->prepare('UPDATE pending_rewards SET status = "approved", approved_at = ? WHERE id = ? AND status = "pending_approval"');
                    $upd->execute([time(), (int)$row['id']]);
                    if ($upd->rowCount() === 1) {
                        $bal = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
                        $bal->execute([(int)$row['reward'], (int)$row['user_id']]);
                        $_SESSION['flash_success'] = 'Đã duyệt +' . formatVnd((int)$row['reward']) . ' vào số dư.';
                    }
                }
            } elseif ($actionType === 'reject_pending') {
                $upd = $pdo->prepare('UPDATE pending_rewards SET status = "rejected" WHERE id = ? AND status = "pending_approval"');
                $upd->execute([$itemId]);
                if ($upd->rowCount() === 1) {
                    $_SESSION['flash_success'] = 'Đã từ chối khoản chờ duyệt #' . $itemId . '.';
                }
            } elseif ($actionType === 'mark_paid') {
                $upd = $pdo->prepare('UPDATE withdraws SET status = "paid" WHERE id = ? AND status = "pending"');
                $upd->execute([$itemId]);
                if ($upd->rowCount() === 1) {
                    $_SESSION['flash_success'] = 'Đã đánh dấu lệnh rút #' . $itemId . ' là PAID.';
                }
            } elseif ($actionType === 'reject_withdraw') {
                $sel = $pdo->prepare('SELECT id, user_id, amount FROM withdraws WHERE id = ? AND status = "pending" FOR UPDATE');
                $sel->execute([$itemId]);
                $wd = $sel->fetch();
                if ($wd) {
                    $upd = $pdo->prepare('UPDATE withdraws SET status = "rejected" WHERE id = ? AND status = "pending"');
                    $upd->execute([$itemId]);
                    if ($upd->rowCount() === 1) {
                        $refund = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
                        $refund->execute([(int)$wd['amount'], (int)$wd['user_id']]);
                        $_SESSION['flash_success'] = 'Đã từ chối lệnh rút #' . $itemId . ' và hoàn ' . formatVnd((int)$wd['amount']) . '.';
                    }
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_error'] = 'Lỗi xử lý thao tác duyệt.';
        }
    }

    header('Location: admin.php');
    exit;
}

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$pendingList = [];
$withdrawList = [];
        if ($isAdmin) {
            $pendingList = $pdo->query(
                "SELECT p.id, u.username, p.alias_code, p.reward, p.status, p.unlock_at
                 FROM pending_rewards p JOIN users u ON u.id = p.user_id
                 ORDER BY FIELD(p.status, 'pending_approval', 'approved', 'rejected'), p.id DESC LIMIT 30"
            )->fetchAll();

            $withdrawList = $pdo->query(
                "SELECT w.id, u.username, w.method, w.account_info, w.amount, w.status, w.pay_deadline
                 FROM withdraws w JOIN users u ON u.id = w.user_id
                 ORDER BY FIELD(w.status, 'pending', 'paid', 'rejected'), w.id DESC LIMIT 30"
            )->fetchAll();
        }
?>
            
<!DOCTYPE html>
<html lang="vi" class="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin — KhoDongLanh</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#090d16] text-slate-100">
  <header class="border-b border-slate-800 bg-[#111827]">
    <div class="max-w-6xl mx-auto px-4 h-16 flex items-center justify-between">
      <div class="font-extrabold text-white">❄️ KhoDongLanh Admin</div>
      <div class="flex items-center gap-2">
        <a href="index.php" class="px-3 py-1.5 rounded-lg bg-slate-800 text-xs font-semibold text-slate-200">Về User App</a>
        <?php if ($isAdmin): ?>
          <a href="?admin_logout=1" class="px-3 py-1.5 rounded-lg bg-rose-500/20 text-rose-300 text-xs font-semibold">Thoát Admin</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="max-w-6xl mx-auto px-4 py-6 space-y-6">
    <?php if ($flashSuccess): ?>
      <div class="p-4 rounded-xl bg-emerald-500/15 border border-emerald-500/35 text-emerald-300 text-sm font-semibold"><?= e($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if ($flashError): ?>
      <div class="p-4 rounded-xl bg-rose-500/15 border border-rose-500/35 text-rose-300 text-sm font-semibold"><?= e($flashError) ?></div>
    <?php endif; ?>

    <?php if (!$isAdmin): ?>
      <form method="POST" class="max-w-sm mx-auto bg-[#111827] border border-slate-800 rounded-2xl p-6 space-y-4">
        <h1 class="text-lg font-extrabold text-white">Xác thực quản trị viên</h1>
        <input type="password" name="admin_pass" required autocomplete="off" placeholder="Nhập mã Admin..." class="w-full px-3.5 py-2.5 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white" />
        <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-500 text-slate-950 font-bold text-sm">Vào trang duyệt</button>
      </form>
    <?php else: ?>
      <section class="bg-[#111827] border border-slate-800 rounded-2xl p-5 space-y-3">
        <h2 class="text-base font-extrabold text-white">PCS Hiển Thị (+20.000đ • Chờ duyệt 10 ngày)</h2>
        <?php if (!$pendingList): ?>
          <p class="text-xs text-slate-400">Chưa có bản ghi nào.</p>
        <?php else: ?>
          <div class="divide-y divide-slate-800 text-xs">
            <?php foreach ($pendingList as $p): ?>
              <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <div class="font-bold text-white">#<?= (int)$p['id'] ?> • @<?= e((string)$p['username']) ?> • <span class="text-fuchsia-300">+<?= formatVnd((int)$p['reward']) ?></span></div>
                  <div class="text-slate-400">Alias: <?= e((string)$p['alias_code']) ?> • Mở khóa: <?= date('d/m/Y', (int)$p['unlock_at']) ?> • <strong><?= e((string)$p['status']) ?></strong></div>
                </div>
                <?php if ($p['status'] === 'pending_approval'): ?>
                  <div class="flex items-center gap-2 shrink-0">
                    <form method="POST">
                      <input type="hidden" name="action_type" value="approve_pending" />
                      <input type="hidden" name="item_id" value="<?= (int)$p['id'] ?>" />
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-500 text-slate-950 font-bold">Duyệt +20k</button>
                    </form>
                    <form method="POST">
                      <input type="hidden" name="action_type" value="reject_pending" />
                      <input type="hidden" name="item_id" value="<?= (int)$p['id'] ?>" />
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-500/20 text-rose-300 font-semibold">Từ chối</button>
                    </form>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section class="bg-[#111827] border border-slate-800 rounded-2xl p-5 space-y-3">
        <h2 class="text-base font-extrabold text-white">Lệnh Rút Tiền (Max 50.000đ • Pay ≤ 15 ngày)</h2>
        <?php if (!$withdrawList): ?>
          <p class="text-xs text-slate-400">Chưa có lệnh rút tiền nào.</p>
        <?php else: ?>
          <div class="divide-y divide-slate-800 text-xs">
            <?php foreach ($withdrawList as $w): ?>
              <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <div class="font-bold text-white">#<?= (int)$w['id'] ?> • @<?= e((string)$w['username']) ?> • <span class="text-amber-300"><?= formatVnd((int)$w['amount']) ?></span></div>
                  <div class="text-slate-400"><?= e((string)$w['method']) ?>: <?= e((string)$w['account_info']) ?> • Hạn Pay: <?= e((string)$w['pay_deadline']) ?> • <strong><?= e((string)$w['status']) ?></strong></div>
                </div>
                <?php if ($w['status'] === 'pending'): ?>
                  <div class="flex items-center gap-2 shrink-0">
                    <form method="POST">
                      <input type="hidden" name="action_type" value="mark_paid" />
                      <input type="hidden" name="item_id" value="<?= (int)$w['id'] ?>" />
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-500 text-slate-950 font-bold">Đã Pay</button>
                    </form>
                    <form method="POST">
                      <input type="hidden" name="action_type" value="reject_withdraw" />
                      <input type="hidden" name="item_id" value="<?= (int)$w['id'] ?>" />
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-500/20 text-rose-300 font-semibold">Từ chối & Hoàn</button>
                    </form>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>
