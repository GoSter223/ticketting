<?= $this->extend('portal/layout') ?>

<?= $this->section('content') ?>

<!-- Kartu Nomor Antrian yang Baru Saja Diambil (muncul di halaman yang sama) -->
<?php if (! empty($createdTicket) && is_array($createdTicket)): ?>
<section class="card" id="issuedTicketCard" style="margin-bottom:22px; border:2px solid #2563eb;">
    <div class="receipt-hero" style="padding:20px 24px; display:flex; align-items:center; justify-content:space-between; gap:18px; flex-wrap:wrap; text-align:left;">
        <div>
            <div style="font-size:0.8rem; text-transform:uppercase; letter-spacing:0.1em; opacity:0.9;">
                Nomor Antrian Anda Berhasil Diterbitkan
            </div>
            <div style="display:flex; align-items:baseline; gap:14px; flex-wrap:wrap; margin-top:4px;">
                <span style="font-size:3rem; font-weight:900; line-height:1; letter-spacing:0.04em;">
                    <?= esc($createdTicket['queue_number']) ?>
                </span>
                <span class="receipt-code"><?= esc($createdTicket['ticket_code']) ?></span>
                <?php if (! empty($createdTicket['position'])): ?>
                    <span class="badge" style="background:rgba(255,255,255,0.2); color:#fff; padding:5px 12px; font-size:0.82rem;">
                        Antrian ke-<?= (int) $createdTicket['position'] ?>
                    </span>
                <?php endif; ?>
                <?php if (($createdTicket['priority'] ?? 'normal') === 'critical'): ?>
                    <span class="badge" style="background:#dc2626; color:#fff; padding:5px 12px; font-size:0.82rem;">
                        URGENT
                    </span>
                <?php endif; ?>
            </div>
            <div style="font-size:0.86rem; color:#dbeafe; margin-top:8px;">
                <strong><?= esc($createdTicket['reporter_name']) ?></strong> (<?= esc($createdTicket['department']) ?>) &bull;
                <?= esc($createdTicket['description']) ?>
            </div>
        </div>
        <div class="no-print" style="display:flex; gap:8px;">
            <button type="button" class="btn" style="background:#fff; color:#1e3a8a;" onclick="window.print()">Cetak</button>
            <button type="button" class="btn" style="background:rgba(255,255,255,0.16); color:#fff;" onclick="document.getElementById('issuedTicketCard').remove()">Tutup</button>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Statistik Ringkas Real-Time -->
<section class="stats-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
    <div class="stat-card stat-pending">
        <div>
            <div class="stat-label">Antrian Menunggu</div>
            <div class="stat-value" id="stat-pending"><?= (int) $summary['pending_count'] ?></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
        </div>
    </div>

    <div class="stat-card stat-progress">
        <div>
            <div class="stat-label">Sedang Ditangani IT</div>
            <div class="stat-value" id="stat-progress"><?= (int) ($summary['handling_total_count'] ?? $summary['in_progress_count']) ?></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
            </svg>
        </div>
    </div>

    <div class="stat-card stat-done">
        <div>
            <div class="stat-label">Selesai Hari Ini</div>
            <div class="stat-value" id="stat-done"><?= (int) $summary['completed_today_count'] ?></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>
        </div>
    </div>
</section>

<div class="main-grid">
    <!-- KIRI: Form Pengambilan Nomor Antrian -->
    <?php
        $dev         = $deviceInfo ?? [];
        $defaultName = old('reporter_name') !== null && old('reporter_name') !== '' ? old('reporter_name') : ($dev['username'] ?? '');
        $defaultDept = old('department') !== null && old('department') !== '' ? old('department') : ($dev['department'] ?? '');
        $hasPrefill  = $defaultName !== '' && $defaultDept !== '';
    ?>
    <section class="card">
        <div class="card-header">
            <div>
                <h1 class="card-title">Ambil Nomor Antrian IT</h1>
            </div>
        </div>
        <div class="card-body">
            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger"><?= esc(session()->getFlashdata('error')) ?></div>
            <?php endif; ?>

            <?php $errors = session()->getFlashdata('errors'); ?>
            <?php if (! empty($errors) && is_array($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Mohon periksa kembali isian formulir:</strong>
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= esc($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="<?= site_url('ticket/submit') ?>" method="post" id="ticketForm">
                <?= csrf_field() ?>

                <div class="form-grid">
                    <div class="form-group full">
                        <label for="reporter_name">Nama <span class="req">*</span></label>
                        <input type="text" id="reporter_name" name="reporter_name" required <?= ! $hasPrefill ? 'autofocus' : '' ?>
                               value="<?= esc($defaultName) ?>">
                    </div>

                    <div class="form-group full">
                        <label for="department">Departemen <span class="req">*</span></label>
                        <input type="text" id="department" name="department" list="deptList" required
                               value="<?= esc($defaultDept) ?>">
                        <datalist id="deptList">
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= esc($dept) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div class="form-group full">
                        <label for="description">Permasalahan <span class="req">*</span></label>
                        <textarea id="description" name="description" required rows="5" <?= $hasPrefill ? 'autofocus' : '' ?>><?= esc(old('description')) ?></textarea>
                        <div class="chip-group" id="quickChips">
                            <button type="button" class="chip" data-text="Sinyal jaringan lag / lambat">Sinyal Lag</button>
                            <button type="button" class="chip" data-text="Program / aplikasi tidak berjalan">Program Tidak Jalan</button>
                            <button type="button" class="chip" data-text="Printer / barcode scanner bermasalah">Printer / Scanner</button>
                            <button type="button" class="chip" data-text="Komputer / laptop hang atau tidak menyala">PC / Laptop Hang</button>
                            <button type="button" class="chip" data-text="Tidak bisa login / akses ERP">ERP / Login</button>
                        </div>
                    </div>

                    <div class="form-group full">
                        <label>Urgensi <span class="req">*</span></label>
                        <?php $oldPrio = old('priority') ?: 'normal'; ?>
                        <div class="radio-group">
                            <label class="radio-option is-normal">
                                <input type="radio" name="priority" value="normal" <?= $oldPrio !== 'critical' ? 'checked' : '' ?>>
                                <span>Tidak Urgent</span>
                            </label>
                            <label class="radio-option is-urgent">
                                <input type="radio" name="priority" value="critical" <?= $oldPrio === 'critical' ? 'checked' : '' ?>>
                                <span>Urgent</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group full" style="margin-top:6px;">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M22 2L11 13"></path>
                                <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                            </svg>
                            Ambil Nomor Antrian &amp; Kirim ke IT
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- KANAN: Papan Antrian Real-Time -->
    <aside style="display:flex; flex-direction:column; gap:18px;">
        <!-- Sedang Ditangani IT -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Sedang Ditangani IT</h2>
                </div>
                <span class="badge badge-in_progress" id="badge-handling-count"><?= count($summary['current_handling']) ?> aktif</span>
            </div>
            <div class="card-body" style="padding:16px 18px;">
                <div class="queue-list" id="handling-list">
                    <?php if (empty($summary['current_handling'])): ?>
                        <div class="empty-state">Belum ada tiket aktif.</div>
                    <?php else: ?>
                        <?php foreach ($summary['current_handling'] as $t): ?>
                            <div class="queue-item serving">
                                <div class="queue-num"><?= esc($t['queue_number']) ?></div>
                                <div class="queue-meta">
                                    <div class="queue-subject"><?= esc($t['subject']) ?></div>
                                    <div class="queue-sub">
                                        <span><?= esc($t['reporter_name']) ?> (<?= esc($t['department']) ?>)</span>
                                        <span>&bull; IT: <strong><?= esc($t['handled_by'] ?: 'IT Support') ?></strong></span>
                                        <span class="badge <?= ($t['status'] ?? '') === 'waiting_sparepart' ? 'badge-cancelled' : 'badge-in_progress' ?>">
                                            <?= ($t['status'] ?? '') === 'waiting_sparepart' ? 'Waiting Sparepart' : 'On Repair' ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Daftar Antrian Menunggu -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Daftar Antrian Menunggu</h2>
                </div>
                <span class="badge badge-pending" id="badge-waiting-count"><?= count($summary['waiting_queue']) ?> antrian</span>
            </div>
            <div class="card-body" style="padding:16px 18px;">
                <div class="queue-list" id="waiting-list">
                    <?php if (empty($summary['waiting_queue'])): ?>
                        <div class="empty-state">Tidak ada antrian menunggu.</div>
                    <?php else: ?>
                        <?php foreach ($summary['waiting_queue'] as $t): ?>
                            <div class="queue-item">
                                <div class="queue-num"><?= esc($t['queue_number']) ?></div>
                                <div class="queue-meta">
                                    <div class="queue-subject"><?= esc($t['subject']) ?></div>
                                    <div class="queue-sub">
                                        <span><?= esc($t['reporter_name']) ?> &bull; <?= esc($t['department']) ?></span>
                                        <?php if (($t['priority'] ?? 'normal') === 'critical'): ?>
                                            <span class="badge prio-critical">URGENT</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </aside>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function() {
    const liveUrl = <?= json_encode(site_url('api/queue/live')) ?>;

    // Quick problem chips: isi cepat ke kotak Permasalahan
    const descInput = document.getElementById('description');
    document.querySelectorAll('#quickChips .chip').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#quickChips .chip').forEach(c => c.classList.remove('selected'));
            btn.classList.add('selected');
            const current = descInput.value.trim();
            if (!current) {
                descInput.value = btn.dataset.text + ' — ';
            } else if (!current.toLowerCase().includes(btn.dataset.text.toLowerCase())) {
                descInput.value = btn.dataset.text + ': ' + current;
            }
            descInput.focus();
        });
    });

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function refreshLiveQueue() {
        try {
            const res = await fetch(liveUrl, { cache: 'no-store' });
            if (!res.ok) return;
            const json = await res.json();
            const d = json.data;
            if (!d) return;

            document.getElementById('stat-pending').textContent = d.pending_count ?? 0;
            document.getElementById('stat-progress').textContent = d.handling_total_count ?? d.in_progress_count ?? 0;
            document.getElementById('stat-done').textContent = d.completed_today_count ?? 0;

            const handling = d.current_handling || [];
            document.getElementById('badge-handling-count').textContent = handling.length + ' aktif';
            const hList = document.getElementById('handling-list');
            if (handling.length === 0) {
                hList.innerHTML = '<div class="empty-state">Belum ada tiket aktif.</div>';
            } else {
                hList.innerHTML = handling.map(t => `
                    <div class="queue-item serving">
                        <div class="queue-num">${escHtml(t.queue_number)}</div>
                        <div class="queue-meta">
                            <div class="queue-subject">${escHtml(t.subject)}</div>
                            <div class="queue-sub">
                                <span>${escHtml(t.reporter_name)} (${escHtml(t.department)})</span>
                                <span>&bull; IT: <strong>${escHtml(t.handled_by || 'IT Support')}</strong></span>
                                <span class="badge ${t.status === 'waiting_sparepart' ? 'badge-cancelled' : 'badge-in_progress'}">
                                    ${t.status === 'waiting_sparepart' ? 'Waiting Sparepart' : 'On Repair'}
                                </span>
                            </div>
                        </div>
                    </div>
                `).join('');
            }

            const waiting = d.waiting_queue || [];
            document.getElementById('badge-waiting-count').textContent = waiting.length + ' antrian';
            const wList = document.getElementById('waiting-list');
            if (waiting.length === 0) {
                wList.innerHTML = '<div class="empty-state">Tidak ada antrian menunggu.</div>';
            } else {
                wList.innerHTML = waiting.map(t => `
                    <div class="queue-item">
                        <div class="queue-num">${escHtml(t.queue_number)}</div>
                        <div class="queue-meta">
                            <div class="queue-subject">${escHtml(t.subject)}</div>
                            <div class="queue-sub">
                                <span>${escHtml(t.reporter_name)} &bull; ${escHtml(t.department)}</span>
                                ${t.priority === 'critical' ? '<span class="badge prio-critical">URGENT</span>' : ''}
                            </div>
                        </div>
                    </div>
                `).join('');
            }
        } catch (e) {}
    }

    setInterval(refreshLiveQueue, 5000);
})();
</script>
<?= $this->endSection() ?>
