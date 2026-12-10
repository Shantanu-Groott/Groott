<?php
/**
 * Kalavanta Edutech - Student Assignments Desk
 * Displays published assignments for enrolled courses with filter pills, search,
 * submission status tracking, inline URL/notes submission, and graded feedback.
 */

$assignList = $assignments ?? [];
$courses = $courseOptions ?? [];
$total = (int)($totalAssignments ?? count($assignList));
$pending = (int)($pendingCount ?? 0);
$submitted = (int)($submittedCount ?? 0);
$graded = (int)($gradedCount ?? 0);
$avgPct = $avgGradedPct ?? null;
$contentOk = $contentAvailable ?? true;
?>

<div class="assignments-desk-wrapper" style="display: flex; flex-direction: column; gap: 22px; max-width: 1200px; margin: 0 auto;">

    <!-- ==================================================== -->
    <!-- 1. TOP 4 SUMMARY METRIC CARDS                        -->
    <!-- ==================================================== -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 18px;">

        <!-- Card 1: Total Assignments -->
        <div style="background: #ffffff; border: 1px solid #d9ebd9; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #eaf5ee; color: #2d6a4f; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" />
                            <rect x="9" y="3" width="6" height="4" rx="1" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Total Assignments</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $total ?>
                </div>
                <div style="font-size: 0.72rem; color: #2d6a4f; font-weight: 700;">
                    Across enrolled courses
                </div>
            </div>
        </div>

        <!-- Card 2: Pending -->
        <div style="background: #ffffff; border: 1px solid #fce8d5; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Pending</span>
                </div>
                <div id="kpi-pending-count" style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $pending ?>
                </div>
                <div style="font-size: 0.72rem; color: #b45309; font-weight: 700;">
                    <?= $pending > 0 ? 'Awaiting submission' : 'All caught up' ?>
                </div>
            </div>
        </div>

        <!-- Card 3: Submitted -->
        <div style="background: #ffffff; border: 1px solid #dde7f3; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #e8f0fe; color: #1a73e8; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0-12l-4 4m4-4l4 4" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Submitted</span>
                </div>
                <div id="kpi-submitted-count" style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $submitted ?>
                </div>
                <div style="font-size: 0.72rem; color: #1a73e8; font-weight: 700;">
                    Under faculty review
                </div>
            </div>
        </div>

        <!-- Card 4: Graded -->
        <div style="background: #ffffff; border: 1px solid #d9ebd9; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #eaf5ee; color: #1c4b32; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Graded</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $graded ?>
                </div>
                <div style="font-size: 0.72rem; color: #2d6a4f; font-weight: 700;">
                    <?= $avgPct !== null ? ('Avg score: ' . number_format((float)$avgPct, 1) . '%') : 'Evaluated work' ?>
                </div>
            </div>
        </div>

    </div>

    <?php if (!$contentOk): ?>
        <div style="background: #fefce8; border: 1px solid #fde68a; border-radius: 16px; padding: 14px 18px; color: #854d0e; font-size: 0.85rem; font-weight: 600;">
            The coursework catalog is temporarily unavailable. Please try again shortly.
        </div>
    <?php endif; ?>

    <!-- ==================================================== -->
    <!-- 2. MAIN WHITE CONTAINER CARD                         -->
    <!-- ==================================================== -->
    <div style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 22px; padding: 24px 28px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.02);">

        <!-- Filter Pills & Course / Sort Controls -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; margin-bottom: 22px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;" id="assignFilterGroup">
                <button type="button" class="assign-filter-pill active" data-status="all" onclick="setStatusFilter('all', this)">All</button>
                <button type="button" class="assign-filter-pill" data-status="pending" onclick="setStatusFilter('pending', this)">Pending</button>
                <button type="button" class="assign-filter-pill" data-status="submitted" onclick="setStatusFilter('submitted', this)">Submitted</button>
                <button type="button" class="assign-filter-pill" data-status="graded" onclick="setStatusFilter('graded', this)">Graded</button>
            </div>

            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <?php if (count($courses) > 1): ?>
                    <div style="position: relative; display: inline-block;">
                        <select id="courseFilterSelect" onchange="applyAssignmentFilters()" style="appearance: none; -webkit-appearance: none; background: #ffffff; border: 1px solid #dbe5db; border-radius: 9999px; padding: 7px 32px 7px 14px; font-size: 0.83rem; font-weight: 600; color: #183324; cursor: pointer; outline: none;">
                            <option value="all">All Courses</option>
                            <?php foreach ($courses as $cCode => $cName): ?>
                                <option value="<?= htmlspecialchars($cCode) ?>"><?= htmlspecialchars($cCode . ' · ' . $cName) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); pointer-events: none; color: #627467; font-size: 0.7rem;">&#9660;</span>
                    </div>
                <?php endif; ?>

                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="font-size: 0.84rem; color: #627467; font-weight: 500;">Sort by:</span>
                    <div style="position: relative; display: inline-block;">
                        <select id="assignSortSelect" onchange="sortAssignments(this.value)" style="appearance: none; -webkit-appearance: none; background: #ffffff; border: 1px solid #dbe5db; border-radius: 9999px; padding: 7px 32px 7px 14px; font-size: 0.83rem; font-weight: 600; color: #183324; cursor: pointer; outline: none;">
                            <option value="due_asc">Due Date (Earliest)</option>
                            <option value="due_desc">Due Date (Latest)</option>
                            <option value="title_asc">Title (A–Z)</option>
                        </select>
                        <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); pointer-events: none; color: #627467; font-size: 0.7rem;">&#9660;</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assignments List -->
        <div id="assignmentsListContainer" style="display: flex; flex-direction: column; gap: 16px;">
            <?php if (empty($assignList)): ?>
                <div style="text-align: center; padding: 48px 20px; background: #fafcfa; border: 1px dashed #d1ded4; border-radius: 18px;">
                    <p style="font-size: 1rem; font-weight: 700; color: #183324; margin: 0 0 6px 0;">No assignments assigned yet</p>
                    <p style="font-size: 0.84rem; color: #627467; margin: 0 0 16px 0;">Coursework assignments for your enrolled courses will appear here once published.</p>
                    <a href="/student/curriculum" style="display: inline-block; background: #1c4b32; color: #ffffff; text-decoration: none; border-radius: 999px; padding: 9px 20px; font-size: 0.84rem; font-weight: 700;">Browse Curriculum &rarr;</a>
                </div>
            <?php else: ?>
                <?php foreach ($assignList as $a): ?>
                    <?php
                        $st = $a['status'];
                        $isGraded = ($st === 'graded');
                        $isSubmitted = ($st === 'submitted');
                        $badgeBg = $isGraded ? '#eaf5ee' : ($isSubmitted ? '#e0f2fe' : '#fef3c7');
                        $badgeColor = $isGraded ? '#1c4b32' : ($isSubmitted ? '#0369a1' : '#92400e');
                        if ($isGraded) {
                            $scoreText = $a['score'] !== null ? ($a['score'] . '/' . $a['max_score']) : 'Graded';
                            $badgeText = 'Graded · ' . $scoreText . ($a['grade'] !== '' ? ' (' . $a['grade'] . ')' : '');
                        } elseif ($isSubmitted) {
                            $badgeText = 'Submitted';
                        } else {
                            $badgeText = !empty($a['is_overdue']) ? 'Overdue · Pending' : 'Pending';
                        }

                        $searchBlob = strtolower(trim($a['title'] . ' ' . $a['course_code'] . ' ' . $a['course_name'] . ' ' . $a['module_title'] . ' ' . $a['instructions']));
                    ?>
                    <div class="assignment-row-card"
                         data-id="<?= htmlspecialchars($a['id']) ?>"
                         data-status="<?= htmlspecialchars($st) ?>"
                         data-course="<?= htmlspecialchars($a['course_code']) ?>"
                         data-due="<?= (int)$a['due_ts'] ?>"
                         data-title="<?= htmlspecialchars(strtolower($a['title'])) ?>"
                         data-search="<?= htmlspecialchars($searchBlob) ?>"
                         style="background: #ffffff; border: 1px solid #eef3ef; border-radius: 18px; padding: 20px 24px; transition: border-color 0.2s ease, box-shadow 0.2s ease;">

                        <!-- Top Metadata & Status Badge -->
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; flex-wrap: wrap; margin-bottom: 10px;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <span style="background: #eaf5ee; color: #1c4b32; font-size: 0.74rem; font-weight: 800; padding: 3px 10px; border-radius: 999px;">
                                    <?= htmlspecialchars($a['course_code']) ?>
                                </span>
                                <span style="font-size: 0.8rem; font-weight: 600; color: #4f6657;">
                                    <?= htmlspecialchars($a['module_title']) ?>
                                </span>
                            </div>

                            <span class="assignment-status-badge" style="font-size: 0.76rem; font-weight: 800; background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; padding: 5px 12px; border-radius: 999px; white-space: nowrap;">
                                <?= htmlspecialchars($badgeText) ?>
                            </span>
                        </div>

                        <!-- Title & Instructions -->
                        <h3 style="font-size: 1.08rem; font-weight: 800; color: #183324; margin: 0 0 6px 0; line-height: 1.35;">
                            <?= htmlspecialchars($a['title']) ?>
                        </h3>
                        <?php if ($a['instructions'] !== ''): ?>
                            <p style="font-size: 0.86rem; color: #4f6657; margin: 0 0 12px 0; line-height: 1.5;">
                                <?= htmlspecialchars($a['instructions']) ?>
                            </p>
                        <?php endif; ?>

                        <!-- Meta Row -->
                        <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 18px; font-size: 0.8rem; color: #627467; font-weight: 600; margin-bottom: 14px;">
                            <span style="display: inline-flex; align-items: center; gap: 6px; <?= !empty($a['is_overdue']) ? 'color: #b91c1c;' : '' ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                    <line x1="3" y1="10" x2="21" y2="10"></line>
                                </svg>
                                Due: <?= htmlspecialchars($a['due_formatted']) ?>
                            </span>
                            <span style="display: inline-flex; align-items: center; gap: 6px;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9"></circle>
                                    <path d="M9 12l2 2 4-4"></path>
                                </svg>
                                Max Score: <?= (int)$a['max_score'] ?> pts
                            </span>
                            <?php if ($a['submitted_at_formatted'] !== ''): ?>
                                <span style="display: inline-flex; align-items: center; gap: 6px; color: #0369a1;">
                                    Submitted: <?= htmlspecialchars($a['submitted_at_formatted']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($isGraded): ?>
                            <!-- Graded Feedback & Submission Summary -->
                            <div style="background: #f5fbf7; border: 1px solid #d5e8dc; border-radius: 12px; padding: 12px 16px; display: flex; flex-direction: column; gap: 6px;">
                                <?php if ($a['feedback'] !== ''): ?>
                                    <div style="font-size: 0.84rem; color: #183324; line-height: 1.45;">
                                        <strong style="color: #1c4b32;">Faculty Feedback:</strong> <?= htmlspecialchars($a['feedback']) ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size: 0.84rem; color: #1c4b32; font-weight: 600;">
                                        Evaluated<?= $a['graded_by'] !== '' ? ' by ' . htmlspecialchars($a['graded_by']) : '' ?>.
                                    </div>
                                <?php endif; ?>
                                <?php if ($a['github_url'] !== ''): ?>
                                    <div style="font-size: 0.8rem; color: #4f6657;">
                                        Submitted Link: <a href="<?= htmlspecialchars($a['github_url']) ?>" target="_blank" rel="noopener" style="color: #1c4b32; font-weight: 700; word-break: break-all;"><?= htmlspecialchars($a['github_url']) ?></a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <!-- Submission Form (Pending or Updateable Submitted) -->
                            <form onsubmit="submitAssignmentForm(event, '<?= htmlspecialchars($a['id'], ENT_QUOTES) ?>')"
                                  style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; padding-top: 12px; border-top: 1px solid #f0f5f0;">
                                <input type="url"
                                       name="github_url"
                                       value="<?= htmlspecialchars($a['github_url']) ?>"
                                       placeholder="https://github.com/username/project or submission link"
                                       style="flex: 1.3; min-width: 240px; padding: 9px 14px; border: 1px solid #d5e2d7; border-radius: 10px; font-size: 0.84rem; color: #183324; outline: none;">
                                <input type="text"
                                       name="comments"
                                       value="<?= htmlspecialchars($a['comments']) ?>"
                                       placeholder="Notes or summary for faculty (optional)"
                                       style="flex: 1; min-width: 200px; padding: 9px 14px; border: 1px solid #d5e2d7; border-radius: 10px; font-size: 0.84rem; color: #183324; outline: none;">
                                <button type="submit"
                                        style="background: #1c4b32; color: #ffffff; border: none; border-radius: 9999px; padding: 9px 22px; font-size: 0.83rem; font-weight: 700; cursor: pointer; white-space: nowrap;">
                                    <?= $isSubmitted ? 'Update Submission' : 'Submit Work' ?>
                                </button>
                            </form>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>

                <div id="assignFilterEmptyState" style="display: none; text-align: center; padding: 40px 20px; background: #fafcfa; border: 1px dashed #d1ded4; border-radius: 18px;">
                    <p style="font-size: 0.96rem; font-weight: 700; color: #183324; margin: 0 0 4px 0;">No assignments match your filters</p>
                    <p style="font-size: 0.82rem; color: #627467; margin: 0;">Try clearing your search or switching status filters.</p>
                </div>
            <?php endif; ?>
        </div>

    </div>

</div>

<style>
.assign-filter-pill {
    background: #f3f7f4;
    color: #4f6657;
    border: 1px solid #e1ebe2;
    border-radius: 9999px;
    padding: 7px 18px;
    font-size: 0.83rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
    font-family: inherit;
}
.assign-filter-pill:hover {
    background: #e6efe7;
    color: #183324;
}
.assign-filter-pill.active {
    background: #1c4b32;
    color: #ffffff;
    border-color: #1c4b32;
}
.assignment-row-card:hover {
    border-color: #cfe0d2 !important;
    box-shadow: 0 4px 14px rgba(28, 75, 50, 0.05);
}
</style>

<script>
const ASSIGN_CSRF_TOKEN = <?= json_encode(\App\Core\Csrf::token()) ?>;
let currentStatusFilter = 'all';

function setStatusFilter(status, btn) {
    currentStatusFilter = status;
    document.querySelectorAll('.assign-filter-pill').forEach(p => p.classList.remove('active'));
    if (btn) btn.classList.add('active');
    applyAssignmentFilters();
}

function applyAssignmentFilters() {
    const courseSel = document.getElementById('courseFilterSelect');
    const selectedCourse = courseSel ? courseSel.value : 'all';
    const searchInput = document.querySelector('.search-pill-box input');
    const query = searchInput ? searchInput.value.toLowerCase().trim() : '';

    const cards = document.querySelectorAll('.assignment-row-card');
    let visibleCount = 0;

    cards.forEach(card => {
        const st = card.getAttribute('data-status') || '';
        const cc = card.getAttribute('data-course') || '';
        const hay = card.getAttribute('data-search') || '';

        const matchStatus = (currentStatusFilter === 'all' || st === currentStatusFilter);
        const matchCourse = (selectedCourse === 'all' || cc === selectedCourse);
        const matchSearch = (!query || hay.includes(query));

        if (matchStatus && matchCourse && matchSearch) {
            card.style.display = 'block';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    const empty = document.getElementById('assignFilterEmptyState');
    if (empty) {
        empty.style.display = (cards.length > 0 && visibleCount === 0) ? 'block' : 'none';
    }
}

function sortAssignments(mode) {
    const container = document.getElementById('assignmentsListContainer');
    if (!container) return;
    const cards = Array.from(container.querySelectorAll('.assignment-row-card'));
    const empty = document.getElementById('assignFilterEmptyState');

    cards.sort((a, b) => {
        if (mode === 'due_desc') {
            return Number(b.getAttribute('data-due')) - Number(a.getAttribute('data-due'));
        }
        if (mode === 'title_asc') {
            return (a.getAttribute('data-title') || '').localeCompare(b.getAttribute('data-title') || '');
        }
        return Number(a.getAttribute('data-due')) - Number(b.getAttribute('data-due'));
    });

    cards.forEach(card => container.appendChild(card));
    if (empty) container.appendChild(empty);
}

function submitAssignmentForm(e, assignmentId) {
    e.preventDefault();
    const form = e.target;
    const btn = form.querySelector('button[type="submit"]');
    const origText = btn ? btn.textContent : 'Submit Work';

    const fd = new FormData(form);
    fd.append('_csrf', ASSIGN_CSRF_TOKEN);
    fd.append('assignment_id', assignmentId);

    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Submitting...';
    }

    fetch('/student/assignments/submit', {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            alert(data.message || 'Submission failed.');
            if (btn) {
                btn.disabled = false;
                btn.textContent = origText;
            }
            return;
        }
        window.location.reload();
    })
    .catch(() => {
        alert('Network error submitting assignment.');
        if (btn) {
            btn.disabled = false;
            btn.textContent = origText;
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.querySelector('.search-pill-box input');
    if (searchInput) {
        searchInput.addEventListener('input', applyAssignmentFilters);
    }
});
</script>
