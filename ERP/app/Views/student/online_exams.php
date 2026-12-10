<?php
/**
 * Kalavanta Edutech - Student Online Exams Portal
 * Displays available, upcoming, and completed online examinations.
 * Clicking "View Exam" opens the standalone Exam Briefing & Runner window in a new browser tab.
 */

$examList = $exams ?? [];
$total = (int)($totalExams ?? count($examList));
$avail = (int)($availableCount ?? 0);
$upcom = (int)($upcomingCount ?? 0);
$compl = (int)($completedCount ?? 0);
$avgPct = $avgScorePct ?? null;
?>

<div class="online-exams-wrapper" style="display: flex; flex-direction: column; gap: 22px; max-width: 1200px; margin: 0 auto;">

    <!-- ==================================================== -->
    <!-- 1. TOP 4 SUMMARY METRIC CARDS                        -->
    <!-- ==================================================== -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 18px;">

        <!-- Total Online Exams -->
        <div style="background: #ffffff; border: 1px solid #d9ebd9; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #eaf5ee; color: #2d6a4f; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <rect x="2" y="3" width="20" height="14" rx="2" />
                            <line x1="8" y1="21" x2="16" y2="21" />
                            <line x1="12" y1="17" x2="12" y2="21" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Total Exams</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $total ?>
                </div>
                <div style="font-size: 0.72rem; color: #2d6a4f; font-weight: 700;">
                    Scheduled assessments
                </div>
            </div>
        </div>

        <!-- Available Now -->
        <div style="background: #ffffff; border: 1px solid #d9ebd9; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #dcfce7; color: #15803d; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <polygon points="5 3 19 12 5 21 5 3" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Available Now</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $avail ?>
                </div>
                <div style="font-size: 0.72rem; color: #15803d; font-weight: 700;">
                    <?= $avail > 0 ? 'Open for attempt' : 'None open right now' ?>
                </div>
            </div>
        </div>

        <!-- Upcoming -->
        <div style="background: #ffffff; border: 1px solid #fce8d5; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <circle cx="12" cy="12" r="9" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Upcoming</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $upcom ?>
                </div>
                <div style="font-size: 0.72rem; color: #b45309; font-weight: 700;">
                    Scheduled ahead
                </div>
            </div>
        </div>

        <!-- Completed -->
        <div style="background: #ffffff; border: 1px solid #dde7f3; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #e8f0fe; color: #1a73e8; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Completed</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    <?= $compl ?>
                </div>
                <div style="font-size: 0.72rem; color: #1a73e8; font-weight: 700;">
                    <?= $avgPct !== null ? ('Avg score: ' . number_format((float)$avgPct, 1) . '%') : 'No attempts yet' ?>
                </div>
            </div>
        </div>

    </div>

    <!-- ==================================================== -->
    <!-- 2. MAIN WHITE CONTAINER CARD                         -->
    <!-- ==================================================== -->
    <div style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 22px; padding: 24px 28px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.02);">

        <!-- Filter Pills & Sort Controls -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; margin-bottom: 22px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="exam-filter-pill active" data-filter="all" onclick="filterOnlineExams('all', this)">All</button>
                <button type="button" class="exam-filter-pill" data-filter="available" onclick="filterOnlineExams('available', this)">Available</button>
                <button type="button" class="exam-filter-pill" data-filter="upcoming" onclick="filterOnlineExams('upcoming', this)">Upcoming</button>
                <button type="button" class="exam-filter-pill" data-filter="completed" onclick="filterOnlineExams('completed', this)">Completed</button>
            </div>

            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 0.84rem; color: #627467; font-weight: 500;">Sort by:</span>
                <div style="position: relative; display: inline-block;">
                    <select id="examSortSelect" onchange="sortOnlineExams(this.value)" style="appearance: none; -webkit-appearance: none; background: #ffffff; border: 1px solid #dbe5db; border-radius: 9999px; padding: 7px 32px 7px 14px; font-size: 0.83rem; font-weight: 600; color: #183324; cursor: pointer; outline: none;">
                        <option value="start_asc">Date (Earliest)</option>
                        <option value="start_desc">Date (Latest)</option>
                        <option value="title_asc">Title (A–Z)</option>
                        <option value="marks_desc">Total Marks (Highest)</option>
                    </select>
                    <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); pointer-events: none; color: #627467; font-size: 0.7rem;">&#9660;</span>
                </div>
            </div>
        </div>

        <!-- Online Exams List -->
        <div id="onlineExamsListContainer" style="display: flex; flex-direction: column; gap: 14px;">
            <?php if (empty($examList)): ?>
                <div style="text-align: center; padding: 48px 20px; background: #fafcfa; border: 1px dashed #d1ded4; border-radius: 18px;">
                    <p style="font-size: 1rem; font-weight: 700; color: #183324; margin: 0 0 6px 0;">No online exams published yet</p>
                    <p style="font-size: 0.84rem; color: #627467; margin: 0;">Scheduled online assessments for your enrolled subjects will appear here.</p>
                </div>
            <?php else: ?>
                <?php foreach ($examList as $ex): ?>
                    <?php
                        $availStatus = $ex['availability'] ?? 'available';
                        $filterBucket = ($availStatus === 'in_progress') ? 'available' : $availStatus;
                        $comp = $ex['completed_attempt'] ?? null;

                        if ($availStatus === 'completed') {
                            $badgeBg = '#eaf5ee';
                            $badgeColor = '#1c4b32';
                            $sc = $comp ? number_format((float)$comp['score'], 0) : '0';
                            $tm = $comp ? number_format((float)($comp['total_marks'] ?: $ex['total_marks']), 0) : number_format((float)$ex['total_marks'], 0);
                            $badgeText = "Completed · {$sc}/{$tm}";
                        } elseif ($availStatus === 'in_progress') {
                            $badgeBg = '#e0f2fe';
                            $badgeColor = '#0369a1';
                            $badgeText = 'In Progress';
                        } elseif ($availStatus === 'upcoming') {
                            $badgeBg = '#fef3c7';
                            $badgeColor = '#92400e';
                            $badgeText = 'Upcoming';
                        } elseif ($availStatus === 'closed') {
                            $badgeBg = '#f3f4f6';
                            $badgeColor = '#4b5563';
                            $badgeText = 'Closed';
                        } else {
                            $badgeBg = '#dcfce7';
                            $badgeColor = '#15803d';
                            $badgeText = 'Available';
                        }

                        $startsTs = !empty($ex['starts_at']) ? (int)strtotime((string)$ex['starts_at']) : PHP_INT_MAX;
                        $startsFormatted = !empty($ex['starts_at']) ? date('M d, Y', $startsTs) : 'Open';
                        $endsFormatted = !empty($ex['ends_at']) ? date('M d, Y', strtotime((string)$ex['ends_at'])) : 'Flexible';
                        $negMarks = (float)($ex['negative_marking'] ?? 0);
                        $searchBlob = strtolower(trim(($ex['title'] ?? '') . ' ' . ($ex['subject_code'] ?? '') . ' ' . ($ex['subject_name'] ?? '') . ' ' . ($ex['code'] ?? '')));
                    ?>
                    <div class="online-exam-card"
                         data-status="<?= htmlspecialchars($filterBucket) ?>"
                         data-start="<?= $startsTs ?>"
                         data-title="<?= htmlspecialchars(strtolower((string)($ex['title'] ?? ''))) ?>"
                         data-marks="<?= (float)($ex['total_marks'] ?? 0) ?>"
                         data-search="<?= htmlspecialchars($searchBlob) ?>"
                         style="background: #ffffff; border: 1px solid #eef3ef; border-radius: 18px; padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap; transition: border-color 0.2s ease, box-shadow 0.2s ease;">

                        <!-- Left: Exam Details -->
                        <div style="flex: 1; min-width: 280px;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                                <span style="background: #eaf5ee; color: #1c4b32; font-size: 0.74rem; font-weight: 800; padding: 3px 10px; border-radius: 999px;">
                                    <?= htmlspecialchars((string)$ex['subject_code']) ?>
                                </span>
                                <span style="font-size: 0.8rem; font-weight: 600; color: #4f6657;">
                                    <?= htmlspecialchars((string)$ex['subject_name']) ?>
                                </span>
                            </div>

                            <h3 style="font-size: 1.08rem; font-weight: 800; color: #183324; margin: 0 0 5px 0; line-height: 1.35;">
                                <?= htmlspecialchars((string)$ex['title']) ?>
                            </h3>

                            <?php if (!empty($ex['description'])): ?>
                                <p style="font-size: 0.85rem; color: #5b7263; margin: 0 0 11px 0; line-height: 1.45;">
                                    <?= htmlspecialchars((string)$ex['description']) ?>
                                </p>
                            <?php endif; ?>

                            <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 16px; font-size: 0.8rem; color: #627467; font-weight: 600;">
                                <span>Duration: <strong style="color: #183324;"><?= (int)$ex['duration_minutes'] ?> mins</strong></span>
                                <span>Questions: <strong style="color: #183324;"><?= (int)$ex['question_count'] ?></strong></span>
                                <span>Total Marks: <strong style="color: #183324;"><?= number_format((float)$ex['total_marks'], 0) ?></strong></span>
                                <span>Passing: <strong style="color: #183324;"><?= number_format((float)$ex['passing_marks'], 0) ?></strong></span>
                                <span>Negative: <strong style="color: #183324;"><?= $negMarks > 0 ? ('-' . number_format($negMarks, 2)) : 'None' ?></strong></span>
                                <span>Window: <strong style="color: #183324;"><?= htmlspecialchars($startsFormatted) ?> – <?= htmlspecialchars($endsFormatted) ?></strong></span>
                            </div>
                        </div>

                        <!-- Right: Status Pill + View Exam (New Tab) Button -->
                        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <span style="font-size: 0.76rem; font-weight: 800; background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; padding: 5px 12px; border-radius: 999px; white-space: nowrap;">
                                <?= htmlspecialchars($badgeText) ?>
                            </span>

                            <a href="/student/online-exams/view?id=<?= (int)$ex['id'] ?>"
                               target="_blank"
                               rel="noopener"
                               style="background: #1c4b32; color: #ffffff; text-decoration: none; border-radius: 9999px; padding: 10px 22px; font-size: 0.84rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; transition: background 0.15s ease;">
                                <span><?= $availStatus === 'completed' ? 'View Result' : ($availStatus === 'in_progress' ? 'Resume Exam' : 'View Exam') ?></span>
                                <span>&rarr;</span>
                            </a>
                        </div>

                    </div>
                <?php endforeach; ?>

                <div id="examFilterEmptyState" style="display: none; text-align: center; padding: 40px 20px; background: #fafcfa; border: 1px dashed #d1ded4; border-radius: 18px;">
                    <p style="font-size: 0.96rem; font-weight: 700; color: #183324; margin: 0 0 4px 0;">No online exams match your filter</p>
                    <p style="font-size: 0.82rem; color: #627467; margin: 0;">Try clearing your search or choosing another filter.</p>
                </div>
            <?php endif; ?>
        </div>

    </div>

</div>

<style>
.exam-filter-pill {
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
.exam-filter-pill:hover {
    background: #e6efe7;
    color: #183324;
}
.exam-filter-pill.active {
    background: #1c4b32;
    color: #ffffff;
    border-color: #1c4b32;
}
.online-exam-card:hover {
    border-color: #cfe0d2 !important;
    box-shadow: 0 4px 14px rgba(28, 75, 50, 0.05);
}
</style>

<script>
let currentExamFilter = 'all';

function filterOnlineExams(status, btn) {
    currentExamFilter = status;
    document.querySelectorAll('.exam-filter-pill').forEach(p => p.classList.remove('active'));
    if (btn) btn.classList.add('active');
    applyExamSearchAndFilter();
}

function applyExamSearchAndFilter() {
    const searchInput = document.querySelector('.search-pill-box input');
    const query = searchInput ? searchInput.value.toLowerCase().trim() : '';

    const cards = document.querySelectorAll('.online-exam-card');
    let visible = 0;

    cards.forEach(card => {
        const st = card.getAttribute('data-status') || '';
        const hay = card.getAttribute('data-search') || '';
        const matchStatus = (currentExamFilter === 'all' || st === currentExamFilter);
        const matchSearch = (!query || hay.includes(query));

        if (matchStatus && matchSearch) {
            card.style.display = 'flex';
            visible++;
        } else {
            card.style.display = 'none';
        }
    });

    const empty = document.getElementById('examFilterEmptyState');
    if (empty) {
        empty.style.display = (cards.length > 0 && visible === 0) ? 'block' : 'none';
    }
}

function sortOnlineExams(mode) {
    const container = document.getElementById('onlineExamsListContainer');
    if (!container) return;
    const cards = Array.from(container.querySelectorAll('.online-exam-card'));
    const empty = document.getElementById('examFilterEmptyState');

    cards.sort((a, b) => {
        if (mode === 'start_desc') {
            return Number(b.getAttribute('data-start')) - Number(a.getAttribute('data-start'));
        }
        if (mode === 'title_asc') {
            return (a.getAttribute('data-title') || '').localeCompare(b.getAttribute('data-title') || '');
        }
        if (mode === 'marks_desc') {
            return Number(b.getAttribute('data-marks')) - Number(a.getAttribute('data-marks'));
        }
        return Number(a.getAttribute('data-start')) - Number(b.getAttribute('data-start'));
    });

    cards.forEach(card => container.appendChild(card));
    if (empty) container.appendChild(empty);
}

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.querySelector('.search-pill-box input');
    if (searchInput) {
        searchInput.addEventListener('input', applyExamSearchAndFilter);
    }
});
</script>
