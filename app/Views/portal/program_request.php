<?= $this->extend('portal/layout') ?>

<?= $this->section('content') ?>

<!-- Kartu Nomor Antrian Request Program yang Baru Diajukan -->
<?php if (! empty($createdRequest) && is_array($createdRequest)): ?>
<section class="card" id="issuedRequestCard" style="margin-bottom:22px; border:2px solid #2563eb;">
    <div class="receipt-hero" style="padding:20px 24px; display:flex; align-items:center; justify-content:space-between; gap:18px; flex-wrap:wrap; text-align:left;">
        <div>
            <div style="font-size:0.8rem; text-transform:uppercase; letter-spacing:0.1em; opacity:0.9;">
                Request Program Berhasil Diajukan
            </div>
            <div style="display:flex; align-items:baseline; gap:14px; flex-wrap:wrap; margin-top:4px;">
                <span style="font-size:3rem; font-weight:900; line-height:1; letter-spacing:0.04em;">
                    <?= esc($createdRequest['queue_number']) ?>
                </span>
                <span class="receipt-code"><?= esc($createdRequest['request_code']) ?></span>
                <?php if (! empty($createdRequest['position'])): ?>
                    <span class="badge" style="background:rgba(255,255,255,0.2); color:#fff; padding:5px 12px; font-size:0.82rem;">
                        Antrian ke-<?= (int) $createdRequest['position'] ?> (Waiting)
                    </span>
                <?php endif; ?>
            </div>
            <div style="font-size:0.88rem; color:#dbeafe; margin-top:8px;">
                <strong><?= esc($createdRequest['program_name']) ?></strong> &mdash; <?= esc($createdRequest['program_purpose']) ?><br>
                Pemohon: <strong><?= esc($createdRequest['reporter_name']) ?></strong> (<?= esc($createdRequest['department']) ?>)
                <?php if (! empty($createdRequest['flowchart_name'])): ?>
                    &bull; Flowchart: <strong><?= esc($createdRequest['flowchart_name']) ?></strong>
                <?php endif; ?>
            </div>
        </div>
        <div class="no-print" style="display:flex; gap:8px;">
            <button type="button" class="btn" style="background:#fff; color:#1e3a8a;" onclick="window.print()">Cetak</button>
            <button type="button" class="btn" style="background:rgba(255,255,255,0.16); color:#fff;" onclick="document.getElementById('issuedRequestCard').remove()">Tutup</button>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Statistik Ringkas Real-Time Request Program (Klik card untuk buka daftar tabel lengkap) -->
<section class="stats-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
    <a href="<?= site_url('request-program/list?status=waiting') ?>" class="stat-card stat-pending stat-clickable" title="Klik untuk melihat seluruh Request Program berstatus Waiting">
        <div>
            <div class="stat-label">Waiting</div>
            <div class="stat-value" id="pr-stat-waiting"><?= (int) $summary['waiting_count'] ?></div>
            <div class="stat-action">Lihat daftar <span class="stat-arrow">&rarr;</span></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
        </div>
    </a>

    <a href="<?= site_url('request-program/list?status=in_progress') ?>" class="stat-card stat-progress stat-clickable" title="Klik untuk melihat seluruh Request Program berstatus In Progress">
        <div>
            <div class="stat-label">In Progress</div>
            <div class="stat-value" id="pr-stat-progress"><?= (int) $summary['in_progress_count'] ?></div>
            <div class="stat-action">Lihat daftar <span class="stat-arrow">&rarr;</span></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <polyline points="16 18 22 12 16 6"></polyline>
                <polyline points="8 6 2 12 8 18"></polyline>
            </svg>
        </div>
    </a>

    <a href="<?= site_url('request-program/list?status=delay') ?>" class="stat-card stat-delay stat-clickable" title="Klik untuk melihat seluruh Request Program berstatus Delay">
        <div>
            <div class="stat-label">Delay (Dijeda)</div>
            <div class="stat-value" id="pr-stat-delay"><?= (int) $summary['delay_count'] ?></div>
            <div class="stat-action">Lihat daftar <span class="stat-arrow">&rarr;</span></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <rect x="6" y="4" width="4" height="16"></rect>
                <rect x="14" y="4" width="4" height="16"></rect>
            </svg>
        </div>
    </a>

    <a href="<?= site_url('request-program/list?status=completed') ?>" class="stat-card stat-done stat-clickable" title="Klik untuk melihat seluruh Request Program yang Selesai / OK">
        <div>
            <div class="stat-label">Selesai / OK</div>
            <div class="stat-value" id="pr-stat-done"><?= (int) $summary['completed_total_count'] ?></div>
            <div class="stat-action">Lihat daftar <span class="stat-arrow">&rarr;</span></div>
        </div>
        <div class="stat-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>
        </div>
    </a>
</section>

<div class="main-grid">
    <!-- KIRI: FORM APP REQUEST -->
    <?php
        $dev         = $deviceInfo ?? [];
        $defaultDept = old('department') !== null && old('department') !== '' ? old('department') : ($dev['department'] ?? '');
        $defaultName = old('reporter_name') !== null && old('reporter_name') !== '' ? old('reporter_name') : ($dev['username'] ?? '');
        $hasPrefill  = $defaultDept !== '' && $defaultName !== '';
    ?>
    <section class="card">
        <div class="card-header" style="justify-content:center; text-align:center;">
            <div>
                <h1 class="card-title" style="font-size:1.35rem; letter-spacing:0.03em; text-transform:uppercase;">FORM APP REQUEST</h1>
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

            <form action="<?= site_url('request-program/submit') ?>" method="post" enctype="multipart/form-data" id="programRequestForm">
                <?= csrf_field() ?>

                <div class="app-req-form">
                    <div class="app-req-row">
                        <label for="department" class="app-req-label">DEPARTEMENT <span class="req">*</span></label>
                        <div class="app-req-field">
                            <input type="text" id="department" name="department" list="deptList" required <?= ! $hasPrefill ? 'autofocus' : '' ?>
                                   value="<?= esc($defaultDept) ?>">
                            <datalist id="deptList">
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= esc($dept) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>

                    <div class="app-req-row">
                        <label for="reporter_name" class="app-req-label">USER <span class="req">*</span></label>
                        <div class="app-req-field">
                            <input type="text" id="reporter_name" name="reporter_name" required
                                   value="<?= esc($defaultName) ?>">
                        </div>
                    </div>

                    <div class="app-req-row">
                        <label for="program_name" class="app-req-label">NAMA PROGRAM <span class="req">*</span></label>
                        <div class="app-req-field">
                            <input type="text" id="program_name" name="program_name" required <?= $hasPrefill ? 'autofocus' : '' ?>
                                   value="<?= esc(old('program_name')) ?>">
                        </div>
                    </div>

                    <div class="app-req-row">
                        <label for="program_purpose" class="app-req-label">TUJUAN PROGRAM <span class="req">*</span></label>
                        <div class="app-req-field">
                            <input type="text" id="program_purpose" name="program_purpose" required
                                   value="<?= esc(old('program_purpose')) ?>">
                        </div>
                    </div>

                    <div class="app-req-row app-req-row-top">
                        <label for="detail" class="app-req-label">DETAIL <span class="req">*</span></label>
                        <div class="app-req-field">
                            <textarea id="detail" name="detail" required rows="7"><?= esc(old('detail')) ?></textarea>
                        </div>
                    </div>

                    <div class="app-req-row">
                        <label for="flowchart" class="app-req-label" style="text-transform:none; color:#0f172a; font-weight:700;">Lampiran Flowchart</label>
                        <div class="app-req-field">
                            <div class="flowchart-upload-row">
                                <label for="flowchart" class="btn-choose-file">Choose File</label>
                                <input type="file" id="flowchart" name="flowchart" class="file-hidden"
                                       accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.bmp,.svg,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.vsd,.vsdx,.drawio,.zip,.rar">
                                <span class="file-chosen-name" id="flowchartFileName">No file chosen</span>
                                <span class="max-size-note">Maks. 25MB</span>
                            </div>
                        </div>
                    </div>

                    <div class="app-req-row app-req-row-top">
                        <div class="app-req-label note-red-label">NOTE :</div>
                        <div class="app-req-field note-red-text">
                            Harap untuk menulis detail aplikasi dengan baik dan menyertakan FlowChart Aplikasi yang diinginkan
                        </div>
                    </div>

                    <div class="app-req-row">
                        <div class="app-req-label"></div>
                        <div class="app-req-field">
                            <button type="submit" class="btn btn-primary btn-lg">Submit</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <!-- KANAN: Papan Antrian & Status Request Program Real-Time -->
    <aside style="display:flex; flex-direction:column; gap:18px;">
        <!-- Sedang Dikerjakan / Delay -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Progres Pengerjaan Program</h2>
                </div>
                <span class="badge badge-in_progress" id="pr-badge-working"><?= count($summary['current_working']) ?> aktif</span>
            </div>
            <div class="card-body" style="padding:16px 18px;">
                <div class="queue-list" id="pr-working-list">
                    <?php if (empty($summary['current_working'])): ?>
                        <div class="empty-state">Belum ada request program yang sedang dikerjakan saat ini.</div>
                    <?php else: ?>
                        <?php foreach ($summary['current_working'] as $r): ?>
                            <div class="queue-item <?= $r['status'] === 'in_progress' ? 'serving' : '' ?>">
                                <div class="queue-num"><?= esc($r['queue_number']) ?></div>
                                <div class="queue-meta">
                                    <div class="queue-subject"><?= esc($r['program_name']) ?></div>
                                    <div class="queue-sub">
                                        <span><?= esc($r['reporter_name']) ?> (<?= esc($r['department']) ?>)</span>
                                        <span>&bull; IT: <strong><?= esc($r['handled_by'] ?: 'Tim IT') ?></strong></span>
                                        <span class="badge <?= $r['status'] === 'delay' ? 'badge-delay' : 'badge-in_progress' ?>">
                                            <?= $r['status'] === 'delay' ? 'Delay' : 'In Progress' ?>
                                        </span>
                                    </div>
                                    <?php if (! empty($r['it_notes'])): ?>
                                        <div style="font-size:0.76rem; color:#475569; margin-top:4px;">Catatan: <?= esc($r['it_notes']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Antrian Menunggu (Waiting) -->
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Antrian Menunggu (Waiting)</h2>
                </div>
                <span class="badge badge-pending" id="pr-badge-waiting"><?= count($summary['waiting_queue']) ?> antrian</span>
            </div>
            <div class="card-body" style="padding:16px 18px;">
                <div class="queue-list" id="pr-waiting-list">
                    <?php if (empty($summary['waiting_queue'])): ?>
                        <div class="empty-state">Tidak ada antrian Request Program yang menunggu.</div>
                    <?php else: ?>
                        <?php foreach ($summary['waiting_queue'] as $r): ?>
                            <div class="queue-item">
                                <div class="queue-num"><?= esc($r['queue_number']) ?></div>
                                <div class="queue-meta">
                                    <div class="queue-subject"><?= esc($r['program_name']) ?></div>
                                    <div class="queue-sub">
                                        <span><?= esc($r['reporter_name']) ?> &bull; <?= esc($r['department']) ?></span>
                                        <span class="badge badge-pending">Waiting</span>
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
    const liveUrl = <?= json_encode(site_url('api/program-requests/live')) ?>;

    // Validasi ukuran file client-side (Maks 25MB) & tampilkan nama file
    const fileInput = document.getElementById('flowchart');
    const fileNameEl = document.getElementById('flowchartFileName');
    if (fileInput && fileNameEl) {
        fileInput.addEventListener('change', () => {
            const f = fileInput.files && fileInput.files[0];
            if (!f) {
                fileNameEl.textContent = 'No file chosen';
                return;
            }
            if (f.size > 26214400) {
                alert('Ukuran file Lampiran Flowchart melebihi batas maksimal 25MB.');
                fileInput.value = '';
                fileNameEl.textContent = 'No file chosen';
                return;
            }
            const mb = (f.size / (1024 * 1024)).toFixed(2);
            fileNameEl.textContent = `${f.name} (${mb} MB)`;
        });
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function refreshLiveProgramQueue() {
        try {
            const res = await fetch(liveUrl, { cache: 'no-store' });
            if (!res.ok) return;
            const json = await res.json();
            const d = json.data;
            if (!d) return;

            document.getElementById('pr-stat-waiting').textContent = d.waiting_count ?? 0;
            document.getElementById('pr-stat-progress').textContent = d.in_progress_count ?? 0;
            document.getElementById('pr-stat-delay').textContent = d.delay_count ?? 0;
            document.getElementById('pr-stat-done').textContent = d.completed_total_count ?? 0;

            const working = d.current_working || [];
            document.getElementById('pr-badge-working').textContent = working.length + ' aktif';
            const wEl = document.getElementById('pr-working-list');
            wEl.innerHTML = working.length === 0
                ? '<div class="empty-state">Belum ada request program yang sedang dikerjakan saat ini.</div>'
                : working.map(r => `
                    <div class="queue-item ${r.status === 'in_progress' ? 'serving' : ''}">
                        <div class="queue-num">${escHtml(r.queue_number)}</div>
                        <div class="queue-meta">
                            <div class="queue-subject">${escHtml(r.program_name)}</div>
                            <div class="queue-sub">
                                <span>${escHtml(r.reporter_name)} (${escHtml(r.department)})</span>
                                <span>&bull; IT: <strong>${escHtml(r.handled_by || 'Tim IT')}</strong></span>
                                <span class="badge ${r.status === 'delay' ? 'badge-delay' : 'badge-in_progress'}">
                                    ${r.status === 'delay' ? 'Delay' : 'In Progress'}
                                </span>
                            </div>
                            ${r.it_notes ? `<div style="font-size:0.76rem; color:#475569; margin-top:4px;">Catatan: ${escHtml(r.it_notes)}</div>` : ''}
                        </div>
                    </div>
                `).join('');

            const waiting = d.waiting_queue || [];
            document.getElementById('pr-badge-waiting').textContent = waiting.length + ' antrian';
            const qEl = document.getElementById('pr-waiting-list');
            qEl.innerHTML = waiting.length === 0
                ? '<div class="empty-state">Tidak ada antrian Request Program yang menunggu.</div>'
                : waiting.map(r => `
                    <div class="queue-item">
                        <div class="queue-num">${escHtml(r.queue_number)}</div>
                        <div class="queue-meta">
                            <div class="queue-subject">${escHtml(r.program_name)}</div>
                            <div class="queue-sub">
                                <span>${escHtml(r.reporter_name)} &bull; ${escHtml(r.department)}</span>
                                <span class="badge badge-pending">Waiting</span>
                            </div>
                        </div>
                    </div>
                `).join('');
        } catch (e) {}
    }

    setInterval(refreshLiveProgramQueue, 5000);
})();
</script>
<?= $this->endSection() ?>
