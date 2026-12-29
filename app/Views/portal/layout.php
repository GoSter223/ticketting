<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Ticketting') ?></title>
    <?php $cssVer = @filemtime(FCPATH . 'assets/css/portal.css') ?: time(); ?>
    <link rel="stylesheet" href="<?= base_url('assets/css/portal.css') . '?v=' . $cssVer ?>">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="<?= site_url('/') ?>" class="brand">
                <div class="brand-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                        <line x1="8" y1="21" x2="16" y2="21"></line>
                        <line x1="12" y1="17" x2="12" y2="21"></line>
                    </svg>
                </div>
                <div>
                    <div class="brand-title">Ticketting</div>
                </div>
            </a>

            <?php $curNav = $activeNav ?? 'it_problem'; ?>
            <nav class="nav-links" aria-label="Menu Utama">
                <a href="<?= site_url('/') ?>" class="nav-link<?= $curNav === 'it_problem' ? ' active' : '' ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                    </svg>
                    IT Problem
                </a>
                <a href="<?= site_url('request-program') ?>" class="nav-link<?= $curNav === 'program_request' ? ' active' : '' ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <polyline points="16 18 22 12 16 6"></polyline>
                        <polyline points="8 6 2 12 8 18"></polyline>
                    </svg>
                    Request Program
                </a>
                <span class="live-pill">
                    <span class="pulse-dot"></span>
                    Terhubung ke IT
                </span>
            </nav>
        </div>
    </header>

    <main class="container">
        <?= $this->renderSection('content') ?>
    </main>

    <footer class="footer">
        Ticketting
    </footer>

    <?= $this->renderSection('scripts') ?>
</body>
</html>
