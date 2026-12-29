<?= $this->extend('portal/layout') ?>

<?= $this->section('content') ?>

<?php
    $statusLabels = [
        'waiting'     => 'Waiting',
        'in_progress' => 'In Progress',
        'delay'       => 'Delay',
        'declined'    => 'Declined',
        'completed'   => 'OK (Selesai)',
    ];
    $statusBadgeClass = [
        'waiting'     => 'badge-pending',
        'in_progress' => 'badge-in_progress',
        'delay'       => 'badge-delay',
        'declined'    => 'badge-declined',
        'completed'   => 'badge-completed',
    ];
    $totalAll = count($items);
?>

<section class="card">
    <div class="card-header list-page-header">
        <div class="list-page-title-wrap">
            <h1 class="card-title" style="font-size:1.22rem;">Daftar Seluruh Request Program</h1>
        </div>
        <div class="list-page-actions">
            <span class="badge badge-pending" id="rowCountBadge" style="padding:7px 12px; font-size:0.79rem;">
                Menampilkan <?= $totalAll ?> dari <?= $totalAll ?> request
            </span>
            <button type="button" class="btn btn-outline" id="btnResetFilters" style="padding:8px 13px; font-size:0.82rem; white-space:nowrap;">
                Reset Filter
            </button>
            <a href="<?= site_url('request-program') ?>" class="btn btn-primary" style="padding:8px 14px; font-size:0.82rem; white-space:nowrap;">
                &larr; Kembali ke Form Request
            </a>
        </div>
    </div>

    <div class="card-body" style="padding:0;">
        <div class="req-table-wrap">
            <table class="req-table" id="programRequestTable">
                <thead>
                    <tr class="req-table-head-row">
                        <th style="width:138px;">Antrian / Kode</th>
                        <th style="width:118px;">Tanggal</th>
                        <th style="width:142px;">Departement</th>
                        <th style="width:138px;">User</th>
                        <th style="min-width:230px;">Nama Program &amp; Tujuan</th>
                        <th style="width:122px;">Flowchart</th>
                        <th style="width:148px;">Status</th>
                        <th style="min-width:175px;">PIC IT &amp; Catatan</th>
                        <th style="width:82px; text-align:center;">Detail</th>
                    </tr>
                    <tr class="req-table-filter-row">
                        <th>
                            <input type="search" class="th-filter" data-filter="code" placeholder="P-001 / REQ">
                        </th>
                        <th>
                            <input type="search" class="th-filter" data-filter="date" placeholder="dd/mm/yyyy">
                        </th>
                        <th>
                            <select class="th-filter" data-filter="department">
                                <option value="">Semua Dept</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= esc(mb_strtolower($dept)) ?>"><?= esc($dept) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <input type="search" class="th-filter" data-filter="user" placeholder="Cari user...">
                        </th>
                        <th>
                            <input type="search" class="th-filter" data-filter="program" placeholder="Cari program / tujuan...">
                        </th>
                        <th>
                            <select class="th-filter" data-filter="flowchart">
                                <option value="">Semua</option>
                                <option value="yes">Ada File</option>
                                <option value="no">Kosong</option>
                            </select>
                        </th>
                        <th>
                            <select class="th-filter" data-filter="status" id="filterStatusSelect">
                                <option value="" <?= $initialStatus === '' ? 'selected' : '' ?>>Semua Status</option>
                                <option value="waiting" <?= $initialStatus === 'waiting' ? 'selected' : '' ?>>Waiting</option>
                                <option value="in_progress" <?= $initialStatus === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                <option value="delay" <?= $initialStatus === 'delay' ? 'selected' : '' ?>>Delay</option>
                                <option value="declined" <?= $initialStatus === 'declined' ? 'selected' : '' ?>>Declined</option>
                                <option value="completed" <?= $initialStatus === 'completed' ? 'selected' : '' ?>>OK (Selesai)</option>
                            </select>
                        </th>
                        <th>
                            <input type="search" class="th-filter" data-filter="pic" placeholder="PIC / catatan...">
                        </th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="programRequestTbody">
                    <?php if (empty($items)): ?>
                        <tr class="empty-row-server">
                            <td colspan="9" style="text-align:center; padding:34px 16px; color:#64748b;">
                                Belum ada data Request Program.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $row): ?>
                            <?php
                                $st        = (string) ($row['status'] ?? 'waiting');
                                $stLabel   = $statusLabels[$st] ?? $st;
                                $stClass   = $statusBadgeClass[$st] ?? 'badge-cancelled';
                                $dateFmt   = ! empty($row['queue_date']) ? date('d/m/Y', strtotime($row['queue_date'])) : '-';
                                $createdId = ! empty($row['created_at']) ? date('d/m/Y H:i', strtotime($row['created_at'])) : '-';
                                $startedId = ! empty($row['started_at']) ? date('d/m/Y H:i', strtotime($row['started_at'])) : 'Belum dimulai';
                                $doneId    = ! empty($row['completed_at']) ? date('d/m/Y H:i', strtotime($row['completed_at'])) : 'Belum selesai';
                                $hasFc     = ! empty($row['flowchart_url']);
                                $rowPayload = [
                                    'queue_number'            => $row['queue_number'] ?? '-',
                                    'request_code'            => $row['request_code'] ?? '-',
                                    'status_label'            => $stLabel,
                                    'status_class'            => $stClass,
                                    'department'              => $row['department'] ?? '-',
                                    'reporter_name'           => $row['reporter_name'] ?? '-',
                                    'location'                => $row['location'] ?? '-',
                                    'program_name'            => $row['program_name'] ?? '-',
                                    'program_purpose'         => $row['program_purpose'] ?? '-',
                                    'detail'                  => $row['detail'] ?? '-',
                                    'flowchart_url'           => $row['flowchart_url'] ?? null,
                                    'flowchart_original_name' => $row['flowchart_original_name'] ?? null,
                                    'handled_by'              => $row['handled_by'] ?: 'Belum ditugaskan',
                                    'it_notes'                => $row['it_notes'] ?? '',
                                    'created_at'              => $createdId,
                                    'started_at'              => $startedId,
                                    'completed_at'            => $doneId,
                                ];
                            ?>
                            <tr class="req-data-row"
                                data-code="<?= esc(mb_strtolower(($row['queue_number'] ?? '') . ' ' . ($row['request_code'] ?? ''))) ?>"
                                data-date="<?= esc(mb_strtolower($dateFmt . ' ' . ($row['queue_date'] ?? ''))) ?>"
                                data-department="<?= esc(mb_strtolower((string) ($row['department'] ?? ''))) ?>"
                                data-user="<?= esc(mb_strtolower((string) ($row['reporter_name'] ?? ''))) ?>"
                                data-program="<?= esc(mb_strtolower(($row['program_name'] ?? '') . ' ' . ($row['program_purpose'] ?? '') . ' ' . ($row['detail'] ?? ''))) ?>"
                                data-flowchart="<?= $hasFc ? 'yes' : 'no' ?>"
                                data-status="<?= esc($st) ?>"
                                data-pic="<?= esc(mb_strtolower(($row['handled_by'] ?? '') . ' ' . ($row['it_notes'] ?? ''))) ?>">
                                <td>
                                    <div class="tbl-queue"><?= esc($row['queue_number']) ?></div>
                                    <div class="tbl-code"><?= esc($row['request_code']) ?></div>
                                </td>
                                <td>
                                    <div style="font-weight:600; color:#0f172a;"><?= esc($dateFmt) ?></div>
                                    <div class="tbl-sub"><?= esc(! empty($row['created_at']) ? date('H:i', strtotime($row['created_at'])) : '') ?></div>
                                </td>
                                <td style="font-weight:600; color:#1e293b;"><?= esc($row['department']) ?></td>
                                <td>
                                    <div style="font-weight:600; color:#0f172a;"><?= esc($row['reporter_name']) ?></div>
                                    <?php if (! empty($row['location']) && $row['location'] !== '-'): ?>
                                        <div class="tbl-sub"><?= esc($row['location']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight:700; color:#0f172a;"><?= esc($row['program_name']) ?></div>
                                    <div class="tbl-sub"><?= esc($row['program_purpose']) ?></div>
                                </td>
                                <td>
                                    <?php if ($hasFc): ?>
                                        <a href="<?= esc($row['flowchart_url']) ?>" target="_blank" rel="noopener" class="fc-link" title="<?= esc($row['flowchart_original_name'] ?: 'Buka Flowchart') ?>">
                                            Lihat File
                                        </a>
                                    <?php else: ?>
                                        <span class="tbl-sub">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= esc($stClass) ?>"><?= esc($stLabel) ?></span>
                                </td>
                                <td>
                                    <div style="font-weight:600; color:#1e293b;"><?= esc($row['handled_by'] ?: '-') ?></div>
                                    <?php if (! empty($row['it_notes'])): ?>
                                        <div class="tbl-sub tbl-note-clamp" title="<?= esc($row['it_notes']) ?>"><?= esc($row['it_notes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <button type="button" class="btn-tbl-detail"
                                            data-detail="<?= esc(json_encode($rowPayload, JSON_UNESCAPED_UNICODE)) ?>">
                                        Detail
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="noFilterMatchRow" style="display:none;">
                            <td colspan="9" style="text-align:center; padding:34px 16px; color:#64748b;">
                                Tidak ada Request Program yang cocok dengan filter yang dipilih.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Modal Detail Request Program -->
<div class="portal-modal-backdrop" id="reqDetailModal" hidden>
    <div class="portal-modal">
        <div class="portal-modal-header">
            <div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span class="tbl-queue" id="mdQueue" style="font-size:1rem;">P-001</span>
                    <span class="badge" id="mdStatusBadge">Waiting</span>
                    <span class="tbl-code" id="mdCode">REQ-...</span>
                </div>
                <h2 id="mdProgramName" style="margin:6px 0 0; font-size:1.15rem; color:#0f172a;">Nama Program</h2>
            </div>
            <button type="button" class="portal-modal-close" id="btnCloseDetailModal" aria-label="Tutup">&times;</button>
        </div>
        <div class="portal-modal-body">
            <div class="md-grid">
                <div>
                    <span class="device-meta-label">Departement</span>
                    <strong id="mdDept">-</strong>
                </div>
                <div>
                    <span class="device-meta-label">User Pemohon</span>
                    <strong id="mdUser">-</strong>
                </div>
                <div>
                    <span class="device-meta-label">PIC IT</span>
                    <strong id="mdPic">-</strong>
                </div>
                <div>
                    <span class="device-meta-label">Diajukan</span>
                    <strong id="mdCreated">-</strong>
                </div>
                <div>
                    <span class="device-meta-label">Mulai Dikerjakan</span>
                    <strong id="mdStarted">-</strong>
                </div>
                <div>
                    <span class="device-meta-label">Selesai (OK)</span>
                    <strong id="mdCompleted">-</strong>
                </div>
            </div>

            <div class="md-section">
                <div class="device-meta-label">Tujuan Program</div>
                <div id="mdPurpose" style="margin-top:4px; font-weight:600; color:#0f172a;">-</div>
            </div>

            <div class="md-section">
                <div class="device-meta-label">Detail Kebutuhan Aplikasi</div>
                <div id="mdDetail" class="md-pre">-</div>
            </div>

            <div class="md-section" id="mdNotesWrap" style="display:none;">
                <div class="device-meta-label">Catatan IT</div>
                <div id="mdNotes" class="md-pre" style="background:#eff6ff; border-color:#bfdbfe;">-</div>
            </div>

            <div class="md-section" id="mdFlowchartWrap" style="display:none;">
                <div class="device-meta-label">Lampiran Flowchart</div>
                <div style="margin-top:6px;">
                    <a href="#" target="_blank" rel="noopener" id="mdFlowchartLink" class="btn btn-primary" style="padding:8px 14px; font-size:0.84rem;">
                        Buka / Unduh Flowchart
                    </a>
                </div>
            </div>
        </div>
        <div class="portal-modal-footer">
            <button type="button" class="btn btn-outline" id="btnCloseDetailModalFooter" style="padding:8px 16px;">Tutup</button>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function() {
    const filterEls = Array.from(document.querySelectorAll('.th-filter'));
    const rows = Array.from(document.querySelectorAll('#programRequestTbody tr.req-data-row'));
    const noMatchRow = document.getElementById('noFilterMatchRow');
    const countBadge = document.getElementById('rowCountBadge');
    const resetBtn = document.getElementById('btnResetFilters');
    const statusSelect = document.getElementById('filterStatusSelect');

    function applyFilters() {
        const filters = {};
        filterEls.forEach(el => {
            filters[el.dataset.filter] = String(el.value || '').trim().toLowerCase();
        });

        let visible = 0;
        rows.forEach(row => {
            const match =
                (!filters.code || (row.dataset.code || '').includes(filters.code)) &&
                (!filters.date || (row.dataset.date || '').includes(filters.date)) &&
                (!filters.department || (row.dataset.department || '') === filters.department) &&
                (!filters.user || (row.dataset.user || '').includes(filters.user)) &&
                (!filters.program || (row.dataset.program || '').includes(filters.program)) &&
                (!filters.flowchart || (row.dataset.flowchart || '') === filters.flowchart) &&
                (!filters.status || (row.dataset.status || '') === filters.status) &&
                (!filters.pic || (row.dataset.pic || '').includes(filters.pic));

            row.style.display = match ? '' : 'none';
            if (match) visible++;
        });

        if (noMatchRow) {
            noMatchRow.style.display = rows.length > 0 && visible === 0 ? '' : 'none';
        }
        if (countBadge) {
            countBadge.textContent = `Menampilkan ${visible} dari ${rows.length} request`;
        }

        // Sinkronkan query ?status= di URL secara halus
        if (statusSelect && window.history && window.history.replaceState) {
            const url = new URL(window.location.href);
            if (statusSelect.value) {
                url.searchParams.set('status', statusSelect.value);
            } else {
                url.searchParams.delete('status');
            }
            window.history.replaceState({}, '', url.toString());
        }
    }

    filterEls.forEach(el => {
        el.addEventListener('input', applyFilters);
        el.addEventListener('change', applyFilters);
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            filterEls.forEach(el => {
                el.value = '';
            });
            applyFilters();
        });
    }

    applyFilters();

    // Modal Detail
    const modal = document.getElementById('reqDetailModal');
    const openModal = () => {
        if (!modal) return;
        modal.hidden = false;
        modal.classList.add('open');
    };
    const closeModal = () => {
        if (!modal) return;
        modal.classList.remove('open');
        modal.hidden = true;
    };

    document.getElementById('btnCloseDetailModal')?.addEventListener('click', closeModal);
    document.getElementById('btnCloseDetailModalFooter')?.addEventListener('click', closeModal);
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeModal();
    });

    document.querySelectorAll('.btn-tbl-detail').forEach(btn => {
        btn.addEventListener('click', () => {
            try {
                const d = JSON.parse(btn.dataset.detail || '{}');
                document.getElementById('mdQueue').textContent = d.queue_number || '-';
                document.getElementById('mdCode').textContent = d.request_code || '-';
                const sb = document.getElementById('mdStatusBadge');
                sb.className = 'badge ' + (d.status_class || 'badge-pending');
                sb.textContent = d.status_label || '-';
                document.getElementById('mdProgramName').textContent = d.program_name || '-';
                document.getElementById('mdDept').textContent = d.department || '-';
                document.getElementById('mdUser').textContent = d.reporter_name || '-';
                document.getElementById('mdPic').textContent = d.handled_by || '-';
                document.getElementById('mdCreated').textContent = d.created_at || '-';
                document.getElementById('mdStarted').textContent = d.started_at || '-';
                document.getElementById('mdCompleted').textContent = d.completed_at || '-';
                document.getElementById('mdPurpose').textContent = d.program_purpose || '-';
                document.getElementById('mdDetail').textContent = d.detail || '-';

                const notesWrap = document.getElementById('mdNotesWrap');
                if (d.it_notes) {
                    document.getElementById('mdNotes').textContent = d.it_notes;
                    notesWrap.style.display = '';
                } else {
                    notesWrap.style.display = 'none';
                }

                const fcWrap = document.getElementById('mdFlowchartWrap');
                const fcLink = document.getElementById('mdFlowchartLink');
                if (d.flowchart_url) {
                    fcLink.href = d.flowchart_url;
                    fcLink.textContent = `Buka / Unduh Flowchart (${d.flowchart_original_name || 'Lampiran'})`;
                    fcWrap.style.display = '';
                } else {
                    fcWrap.style.display = 'none';
                }

                openModal();
            } catch (e) {}
        });
    });
})();
</script>
<?= $this->endSection() ?>
