<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$userId = currentUserId();
$pdo = getPDO();
$user = null;

if ($userId !== null) {
    releaseDuePendingRewards($pdo, $userId);
    $stmt = $pdo->prepare('SELECT id, username, discord_username, balance FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if ($row) {
        $user = $row;
    } else {
        unset($_SESSION['user_id']);
        $userId = null;
    }
}

$taskCards = [
    [
        'source' => 'bbmkts',
        'badge'  => 'BBMKTS API',
        'title'  => 'bbmkts.com (Quick Link)',
        'desc'   => 'Tự động tạo link trỏ về verify.php, thưởng ngẫu nhiên 1.000đ – 2.500đ.',
        'reward' => '1.000đ – 2.500đ',
        'url'    => 'start_task.php?source=bbmkts',
    ],
    [
        'source' => 'layma',
        'badge'  => 'LAYMA API',
        'title'  => 'Layma.net (Quick Link)',
        'desc'   => 'Rút gọn link qua API Layma, nhận thưởng ngẫu nhiên 1.000đ – 2.500đ.',
        'reward' => '1.000đ – 2.500đ',
        'url'    => 'start_task.php?source=layma',
    ],
    [
        'source' => 'link4m',
        'badge'  => 'LINK4M API',
        'title'  => 'Link4M (API v2)',
        'desc'   => 'Vượt link qua Link4M v2, cộng thưởng ngẫu nhiên 1.000đ – 2.500đ.',
        'reward' => '1.000đ – 2.500đ',
        'url'    => 'start_task.php?source=link4m',
    ],
    [
        'source' => 'pcs_review',
        'badge'  => 'PCS REVIEW',
        'title'  => 'PCS Review (Phiên Chợ Số)',
        'desc'   => 'Làm nhiệm vụ review, thưởng ngẫu nhiên 1.000đ – 2.500đ.',
        'reward' => '1.000đ – 2.500đ',
        'url'    => 'start_task.php?source=pcs_review',
    ],
    [
        'source' => 'pcs_tukhoa',
        'badge'  => 'PCS TỪ KHOÁ',
        'title'  => 'PCS Từ Khoá (Phiên Chợ Số)',
        'desc'   => 'Tìm từ khoá theo hướng dẫn, thưởng ngẫu nhiên 1.000đ – 2.500đ.',
        'reward' => '1.000đ – 2.500đ',
        'url'    => 'start_task.php?source=pcs_tukhoa',
    ],
    [
        'source' => 'pcs_hienthi',
        'badge'  => 'PCS HIỂN THỊ',
        'title'  => 'PCS Hiển Thị (+20.000đ)',
        'desc'   => 'Alias ' . PCS_HIENTHI_DEFAULT_ALIAS . ' • Chờ duyệt 10 ngày mới cộng +20.000đ.',
        'reward' => '+20.000đ (10 ngày)',
        'url'    => 'start_task.php?source=pcs_hienthi&alias=' . urlencode(PCS_HIENTHI_DEFAULT_ALIAS),
    ],
];
?>
<!DOCTYPE html>
<html lang="vi" class="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>KhoDongLanh — Vượt Link & Nhiệm Vụ Kiếm Thưởng</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#090d16] text-slate-100">
  <header class="border-b border-slate-800 bg-[#111827]/90 sticky top-0 z-20">
    <div class="max-w-6xl mx-auto px-4 h-16 flex items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <span class="w-9 h-9 rounded-xl bg-gradient-to-br from-cyan-400 to-blue-600 flex items-center justify-center text-slate-950 font-extrabold">❄️</span>
        <div>
          <div class="font-extrabold text-white text-sm sm:text-base leading-none">KhoDongLanh</div>
          <div class="text-[11px] text-cyan-400 mt-0.5">khodonglanh.online</div>
        </div>
      </div>

      <div class="flex items-center gap-2">
        <?php if ($user): ?>
          <span class="hidden sm:inline text-xs text-slate-300">@<?= e((string)$user['username']) ?></span>
          <span class="px-3 py-1.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-400 font-bold text-xs sm:text-sm">
            <?= formatVnd((int)$user['balance']) ?>
          </span>
          <a href="admin.php" class="px-3 py-1.5 rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 border border-cyan-500/30 text-xs font-semibold text-cyan-300">
            Admin
          </a>
          <a href="?logout=1" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200">
            Đăng xuất
          </a>
        <?php else: ?>
          <a href="admin.php" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200">
            Admin
          </a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="max-w-6xl mx-auto px-4 py-6 space-y-6">
    <?php if ($flashSuccess): ?>
      <div class="p-4 rounded-xl bg-emerald-500/15 border border-emerald-500/35 text-emerald-300 text-sm font-semibold">
        <?= e($flashSuccess) ?>
      </div>
    <?php endif; ?>

    <?php if ($flashError): ?>
      <div class="p-4 rounded-xl bg-rose-500/15 border border-rose-500/35 text-rose-300 text-sm font-semibold">
        <?= e($flashError) ?>
      </div>
    <?php endif; ?>

    <?php if (!$user): ?>
      <div class="max-w-md mx-auto bg-[#111827] border border-slate-800 rounded-2xl p-6 space-y-5">
        <div>
          <h1 class="text-xl font-extrabold text-white">Đăng nhập KhoDongLanh</h1>
          <p class="text-xs text-slate-400 mt-1">Task thưởng 1k–2.5k hoặc +20k chờ duyệt 10 ngày • Rút max 50k • Pay ≤ 15 ngày</p>
        </div>

        <a href="discord_oauth.php" class="w-full py-2.5 px-4 rounded-xl bg-[#5865F2] hover:bg-[#4752C4] text-white text-sm font-bold flex items-center justify-center transition">
          Đăng nhập bằng Discord
        </a>

        <div class="text-center text-xs text-slate-500">hoặc đăng nhập bằng Discord Token (tự động mã hóa)</div>

        <form action="login_discord_token.php" method="POST" autocomplete="off" class="space-y-3 border-t border-slate-800 pt-4">
          <label class="block text-xs font-semibold text-slate-300">Discord Token (ẩn & mã hóa)</label>
          <input
            type="password"
            name="discord_token"
            required
            autocomplete="off"
            spellcheck="false"
            placeholder="Dán Discord Token tại đây..."
            class="w-full px-3.5 py-2.5 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white focus:outline-none focus:border-cyan-400"
          />
          <p class="text-[11px] text-slate-400">Token được mã hóa ngay trên server, không lưu plaintext và không xuất ra màn hình.</p>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-sm font-bold text-white hover:brightness-110 transition">
            Xác thực Token & Vào App
          </button>
        </form>

        <form action="auth.php" method="POST" autocomplete="off" class="space-y-3 border-t border-slate-800 pt-4">
          <div class="flex items-center justify-between">
            <label class="text-xs font-semibold text-slate-300">Tài khoản thường</label>
            <select name="mode" class="px-2.5 py-1 rounded-lg bg-[#090d16] border border-slate-700 text-xs text-cyan-300">
              <option value="login">Đăng nhập</option>
              <option value="register">Đăng ký</option>
            </select>
          </div>
          <input type="text" name="username" required placeholder="Tên đăng nhập (3-30 ký tự)" class="w-full px-3.5 py-2 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white" />
          <input type="password" name="password" required placeholder="Mật khẩu (tối thiểu 6 ký tự)" class="w-full px-3.5 py-2 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white" />
          <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs sm:text-sm font-bold text-white transition">
            Tiếp tục với tài khoản
          </button>
        </form>
      </div>
    <?php else: ?>
      <?php
      $todayStart = strtotime('today');
      $doneBySource = [];
      foreach (DAILY_LIMITS as $src => $lim) {
          if ($src === 'pcs_hienthi') {
              $s = $pdo->prepare('SELECT COUNT(*) FROM pending_rewards WHERE user_id = ? AND source = "pcs_hienthi" AND created_at >= ?');
              $s->execute([(int)$user['id'], $todayStart]);
          } else {
              $s = $pdo->prepare('SELECT COUNT(*) FROM task_logs WHERE user_id = ? AND source = ? AND status = "completed" AND created_at >= ?');
              $s->execute([(int)$user['id'], $src, $todayStart]);
          }
          $doneBySource[$src] = (int)$s->fetchColumn();
      }

      $pendingStmt = $pdo->prepare('SELECT COALESCE(SUM(reward), 0) FROM pending_rewards WHERE user_id = ? AND status = "pending_approval"');
      $pendingStmt->execute([(int)$user['id']]);
      $pendingTotal = (int)$pendingStmt->fetchColumn();

      $completedLogsStmt = $pdo->prepare(
          'SELECT source, reward, completed_at FROM task_logs
           WHERE user_id = ? AND status = "completed"
           ORDER BY completed_at DESC, id DESC LIMIT 10'
      );
      $completedLogsStmt->execute([(int)$user['id']]);
      $completedTasks = $completedLogsStmt->fetchAll();

      $pendingRowsStmt = $pdo->prepare('SELECT alias_code, reward, status, unlock_at FROM pending_rewards WHERE user_id = ? ORDER BY id DESC LIMIT 10');
      $pendingRowsStmt->execute([(int)$user['id']]);
      $pendingRows = $pendingRowsStmt->fetchAll();

      $wdStmt = $pdo->prepare('SELECT method, account_info, amount, status, pay_deadline FROM withdraws WHERE user_id = ? ORDER BY id DESC LIMIT 10');
      $wdStmt->execute([(int)$user['id']]);
      $recentWithdraws = $wdStmt->fetchAll();

      $tab = $_GET['tab'] ?? 'overview';
      if (!in_array($tab, ['overview', 'tasks', 'withdraw', 'history'], true)) {
          $tab = 'overview';
      }
      ?>

      <div class="flex flex-wrap gap-2">
        <a href="?tab=overview" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold <?= $tab === 'overview' ? 'bg-cyan-500 text-slate-950' : 'bg-[#111827] text-slate-300 border border-slate-800' ?>">Tổng quan</a>
        <a href="?tab=tasks" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold <?= $tab === 'tasks' ? 'bg-cyan-500 text-slate-950' : 'bg-[#111827] text-slate-300 border border-slate-800' ?>">Nhiệm vụ</a>
        <a href="?tab=withdraw" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold <?= $tab === 'withdraw' ? 'bg-cyan-500 text-slate-950' : 'bg-[#111827] text-slate-300 border border-slate-800' ?>">Rút tiền (Max 50k)</a>
        <a href="?tab=history" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold <?= $tab === 'history' ? 'bg-cyan-500 text-slate-950' : 'bg-[#111827] text-slate-300 border border-slate-800' ?>">Lịch sử & Chờ duyệt</a>
      </div>

      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5">
          <div class="text-xs text-slate-400">Số dư khả dụng</div>
          <div class="text-2xl font-extrabold text-emerald-400 mt-1"><?= formatVnd((int)$user['balance']) ?></div>
        </div>
        <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5">
          <div class="text-xs text-slate-400">Chờ duyệt 10 ngày (PCS)</div>
          <div class="text-2xl font-extrabold text-fuchsia-400 mt-1"><?= formatVnd($pendingTotal) ?></div>
        </div>
        <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5">
          <div class="text-xs text-slate-400">Rút tối đa / lần</div>
          <div class="text-2xl font-extrabold text-white mt-1">50.000 đ</div>
        </div>
        <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5">
          <div class="text-xs text-slate-400">Thời gian Pay</div>
          <div class="text-2xl font-extrabold text-amber-400 mt-1">≤ 15 Ngày</div>
        </div>
      </div>

      <?php if ($tab === 'overview' || $tab === 'tasks'): ?>
        <section class="bg-[#111827] border border-slate-800 rounded-2xl p-6 space-y-4">
          <h2 class="text-lg font-extrabold text-white">Danh sách nhiệm vụ</h2>
          <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($taskCards as $card): ?>
              <?php
              $srcKey = $card['source'];
              $doneVal = $doneBySource[$srcKey] ?? 0;
              $limVal = DAILY_LIMITS[$srcKey] ?? 5;
              ?>
              <div class="p-5 rounded-2xl bg-[#090d16] border border-slate-800 flex flex-col justify-between gap-4">
                <div>
                  <div class="flex items-center justify-between text-xs mb-2">
                    <span class="px-2.5 py-0.5 rounded-full bg-cyan-500/15 text-cyan-300 font-semibold"><?= e($card['badge']) ?></span>
                    <span class="text-slate-400">Hôm nay: <strong class="text-white"><?= $doneVal ?>/<?= $limVal ?></strong></span>
                  </div>
                  <h3 class="font-bold text-white text-base"><?= e($card['title']) ?></h3>
                  <p class="text-xs text-slate-400 mt-1"><?= e($card['desc']) ?></p>
                </div>
                <div class="space-y-2.5">
                  <div class="text-xs text-emerald-400 font-bold">Thưởng: <?= e($card['reward']) ?></div>
                  <a href="<?= e($card['url']) ?>" class="block w-full py-2.5 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-center text-xs sm:text-sm font-bold text-white hover:brightness-110 transition">
                    Làm nhiệm vụ →
                  </a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <?php if ($tab === 'overview' || $tab === 'withdraw'): ?>
        <section class="bg-[#111827] border border-slate-800 rounded-2xl p-6 max-w-xl space-y-4">
          <div>
            <h2 class="text-lg font-extrabold text-white">Rút tiền</h2>
            <p class="text-xs text-slate-400">Tối đa 50.000đ/lần • Thanh toán trong vòng 15 ngày.</p>
          </div>
          <form action="withdraw.php" method="POST" class="space-y-3.5">
            <select name="method" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white">
              <option value="Ngân hàng (VietQR)">Ngân hàng (VietQR)</option>
              <option value="Ví MoMo">Ví MoMo</option>
              <option value="Ví ZaloPay">Ví ZaloPay</option>
            </select>
            <input type="text" name="account_info" required placeholder="Số tài khoản / Ví nhận tiền" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white" />
            <input type="number" name="amount" min="1000" max="50000" step="100" required placeholder="Số tiền rút (tối đa 50.000đ)" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090d16] border border-slate-700 text-sm text-white" />
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-sm font-bold text-white hover:brightness-110 transition">
              Gửi lệnh rút tiền
            </button>
          </form>
        </section>
      <?php endif; ?>

      <?php if ($tab === 'history'): ?>
        <section class="grid lg:grid-cols-3 gap-6">
          <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5 space-y-3">
            <h3 class="font-bold text-white text-base">Task hoàn tất (1k – 2.5k)</h3>
            <?php if (!$completedTasks): ?>
              <p class="text-xs text-slate-400">Chưa có task hoàn tất.</p>
            <?php else: ?>
              <div class="divide-y divide-slate-800 text-xs">
                <?php foreach ($completedTasks as $ct): ?>
                  <div class="py-2.5 flex items-center justify-between gap-2">
                    <div>
                      <div class="font-semibold text-white uppercase"><?= e((string)$ct['source']) ?></div>
                      <div class="text-slate-400"><?= date('d/m/Y H:i', (int)($ct['completed_at'] ?: time())) ?></div>
                    </div>
                    <div class="font-bold text-emerald-400 shrink-0">+<?= formatVnd((int)$ct['reward']) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5 space-y-3">
            <h3 class="font-bold text-white text-base">PCS Hiển Thị (10 ngày)</h3>
            <?php if (!$pendingRows): ?>
              <p class="text-xs text-slate-400">Chưa có bài hiển thị nào.</p>
            <?php else: ?>
              <div class="divide-y divide-slate-800 text-xs">
                <?php foreach ($pendingRows as $pr): ?>
                  <div class="py-2.5 flex items-center justify-between gap-2">
                    <div>
                      <div class="font-semibold text-white"><?= e((string)$pr['alias_code']) ?> • <?= e((string)$pr['status']) ?></div>
                      <div class="text-slate-400">Mở khóa: <?= date('d/m/Y', (int)$pr['unlock_at']) ?></div>
                    </div>
                    <div class="font-bold text-fuchsia-400 shrink-0">+<?= formatVnd((int)$pr['reward']) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="bg-[#111827] border border-slate-800 rounded-2xl p-5 space-y-3">
            <h3 class="font-bold text-white text-base">Lịch sử rút tiền</h3>
            <?php if (!$recentWithdraws): ?>
              <p class="text-xs text-slate-400">Chưa có lệnh rút tiền.</p>
            <?php else: ?>
              <div class="divide-y divide-slate-800 text-xs">
                <?php foreach ($recentWithdraws as $w): ?>
                  <div class="py-2.5 flex items-center justify-between gap-2">
                    <div>
                      <div class="font-semibold text-white"><?= e((string)$w['method']) ?></div>
                      <div class="text-amber-300"><?= e((string)$w['status']) ?> • Pay: <?= e((string)$w['pay_deadline']) ?></div>
                    </div>
                    <div class="font-bold text-rose-300 shrink-0">-<?= formatVnd((int)$w['amount']) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </section>
      <?php endif; ?>
    <?php endif; ?>
  </main>
</body>
</html>
