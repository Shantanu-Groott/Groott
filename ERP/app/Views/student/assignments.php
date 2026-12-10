<?php
/**
 * Kalavanta Edutech - Student Assignments Desk
 * Card list displays clean assignment overview + View Details button.
 * Details modal displays assignment metadata on top and switchable Question / Answer sections below,
 * dynamically rendering Link, File Upload, or Both based on faculty configuration.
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
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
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
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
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

        <!-- Assignments List (Clean overview cards with View Details action) -->
        <div id="assignmentsListContainer" style="display: flex; flex-direction: column; gap: 14px;">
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
                         style="background: #ffffff; border: 1px solid #eef3ef; border-radius: 18px; padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap; transition: border-color 0.2s ease, box-shadow 0.2s ease;">

                        <!-- Left: Course Tag, Title & Meta -->
                        <div style="flex: 1; min-width: 260px;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                                <span style="background: #eaf5ee; color: #1c4b32; font-size: 0.74rem; font-weight: 800; padding: 3px 10px; border-radius: 999px;">
                                    <?= htmlspecialchars($a['course_code']) ?>
                                </span>
                                <span style="font-size: 0.8rem; font-weight: 600; color: #4f6657;">
                                    <?= htmlspecialchars($a['module_title']) ?>
                                </span>
                            </div>

                            <h3 style="font-size: 1.08rem; font-weight: 800; color: #183324; margin: 0 0 6px 0; line-height: 1.35;">
                                <?= htmlspecialchars($a['title']) ?>
                            </h3>

                            <?php if ($a['instructions'] !== ''): ?>
                                <p style="font-size: 0.85rem; color: #5b7263; margin: 0 0 12px 0; line-height: 1.45;">
                                    <?= htmlspecialchars(mb_strimwidth($a['instructions'], 0, 160, '…')) ?>
                                </p>
                            <?php endif; ?>

                            <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 18px; font-size: 0.8rem; color: #627467; font-weight: 600;">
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
                                <span style="display: inline-flex; align-items: center; gap: 6px;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                        <polyline points="14 2 14 8 20 8"></polyline>
                                    </svg>
                                    <?= htmlspecialchars($a['submission_mode_label']) ?>
                                </span>
                            </div>
                        </div>

                        <!-- Right: Status Badge + View Details Button -->
                        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <span style="font-size: 0.76rem; font-weight: 800; background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; padding: 5px 12px; border-radius: 999px; white-space: nowrap;">
                                <?= htmlspecialchars($badgeText) ?>
                            </span>
                            <button type="button"
                                    onclick="openAssignmentModal(<?= htmlspecialchars(json_encode($a['id']), ENT_QUOTES) ?>)"
                                    style="background: #1c4b32; color: #ffffff; border: none; border-radius: 9999px; padding: 10px 22px; font-size: 0.84rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; transition: background 0.15s ease;">
                                <span>View Details</span>
                                <span>&rarr;</span>
                            </button>
                        </div>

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

<!-- ==================================================== -->
<!-- ASSIGNMENT DETAILS MODAL                             -->
<!-- Top: Details of the Assignment                       -->
<!-- Bottom: Switchable Question & Answer Sections        -->
<!-- ==================================================== -->
<div id="assignmentDetailsModal" style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(18, 38, 26, 0.58); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 20px;">
    <div style="background: #ffffff; border-radius: 24px; width: 100%; max-width: 820px; max-height: 90vh; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 24px 48px rgba(0,0,0,0.2);">

        <!-- Modal Header -->
        <div style="padding: 18px 26px; border-bottom: 1px solid #edf2ed; display: flex; align-items: center; justify-content: space-between; gap: 14px; background: #ffffff; flex-shrink: 0;">
            <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                <span id="ad-course-code" style="background: #eaf5ee; color: #1c4b32; font-size: 0.74rem; font-weight: 800; padding: 4px 10px; border-radius: 999px; flex-shrink: 0;">
                    CYB-401
                </span>
                <span id="ad-course-name" style="font-size: 0.86rem; font-weight: 700; color: #4f6657; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    Coursework
                </span>
            </div>
            <button type="button" onclick="closeAssignmentModal()" aria-label="Close"
                    style="width: 34px; height: 34px; border-radius: 50%; border: 1px solid #e1ebe2; background: #f7faf7; color: #183324; font-size: 1.25rem; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center;">
                &times;
            </button>
        </div>

        <!-- Scrollable Modal Body -->
        <div style="padding: 22px 26px 26px 26px; overflow-y: auto; display: flex; flex-direction: column; gap: 20px;">

            <!-- TOP SECTION: Details of the Assignment -->
            <div style="background: #f7faf7; border: 1px solid #e0ece2; border-radius: 16px; padding: 18px 20px; display: flex; flex-direction: column; gap: 14px;">
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                    <div>
                        <span style="font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; color: #2d6a4f;">Assignment Details</span>
                        <h3 id="ad-title" style="font-size: 1.18rem; font-weight: 800; color: #183324; margin: 4px 0 0 0; line-height: 1.3;">
                            Assignment Title
                        </h3>
                    </div>
                    <span id="ad-status-badge" style="font-size: 0.76rem; font-weight: 800; padding: 5px 12px; border-radius: 999px; white-space: nowrap;">
                        Pending
                    </span>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 12px; padding-top: 10px; border-top: 1px solid #e4efe6;">
                    <div>
                        <span style="font-size: 0.72rem; color: #627467; font-weight: 600; display: block;">Module</span>
                        <strong id="ad-module" style="font-size: 0.84rem; color: #183324;">Module 1</strong>
                    </div>
                    <div>
                        <span style="font-size: 0.72rem; color: #627467; font-weight: 600; display: block;">Due Date</span>
                        <strong id="ad-due" style="font-size: 0.84rem; color: #183324;">Feb 02, 2027</strong>
                    </div>
                    <div>
                        <span style="font-size: 0.72rem; color: #627467; font-weight: 600; display: block;">Max Score</span>
                        <strong id="ad-max-score" style="font-size: 0.84rem; color: #183324;">100 pts</strong>
                    </div>
                    <div>
                        <span style="font-size: 0.72rem; color: #627467; font-weight: 600; display: block;">Submission Type</span>
                        <strong id="ad-mode-label" style="font-size: 0.84rem; color: #1c4b32;">Link &amp; File Upload</strong>
                    </div>
                </div>
            </div>

            <!-- BOTTOM SECTION: 2 Switchable Sections (Question | Answer) -->
            <div style="display: flex; flex-direction: column; gap: 16px;">

                <!-- Switcher Bar -->
                <div style="display: inline-flex; align-items: center; background: #eff5f0; padding: 5px; border-radius: 999px; border: 1px solid #dce8de; align-self: flex-start;">
                    <button type="button" id="tab-btn-question" class="assign-modal-tab active" onclick="switchModalTab('question')">
                        Question
                    </button>
                    <button type="button" id="tab-btn-answer" class="assign-modal-tab" onclick="switchModalTab('answer')">
                        Answer
                    </button>
                </div>

                <!-- Panel 1: Question -->
                <div id="tab-panel-question" style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 16px; padding: 20px 22px; display: flex; flex-direction: column; gap: 14px;">
                    <div>
                        <span style="font-size: 0.74rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #627467; display: block; margin-bottom: 8px;">
                            Assignment Prompt &amp; Question
                        </span>
                        <div id="ad-question-text" style="font-size: 0.92rem; color: #183324; line-height: 1.65; white-space: pre-line;"></div>
                    </div>

                    <div id="ad-instructions-wrap" style="display: none; background: #fafcfa; border: 1px solid #e8f0e9; border-radius: 12px; padding: 12px 16px;">
                        <span style="font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #4f6657; display: block; margin-bottom: 4px;">
                            Instructions
                        </span>
                        <div id="ad-instructions-text" style="font-size: 0.85rem; color: #435b4b; line-height: 1.5; white-space: pre-line;"></div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; padding-top: 6px;">
                        <button type="button" onclick="switchModalTab('answer')"
                                style="background: #eaf5ee; color: #1c4b32; border: 1px solid #cfe3d5; border-radius: 999px; padding: 8px 18px; font-size: 0.82rem; font-weight: 700; cursor: pointer;">
                            Go to Answer &rarr;
                        </button>
                    </div>
                </div>

                <!-- Panel 2: Answer -->
                <div id="tab-panel-answer" style="display: none; background: #ffffff; border: 1px solid #e5ece6; border-radius: 16px; padding: 20px 22px; flex-direction: column; gap: 16px;">

                    <div id="ad-submitted-banner" style="display: none; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 12px; padding: 11px 14px; font-size: 0.82rem; color: #0369a1; font-weight: 600;"></div>

                    <!-- Graded Read-only View -->
                    <div id="ad-graded-box" style="display: none; flex-direction: column; gap: 12px;">
                        <div style="background: #f5fbf7; border: 1px solid #d5e8dc; border-radius: 12px; padding: 14px 16px;">
                            <div style="font-size: 0.74rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #1c4b32; margin-bottom: 6px;">
                                Faculty Evaluation
                            </div>
                            <div id="ad-graded-score" style="font-size: 1.05rem; font-weight: 800; color: #183324; margin-bottom: 6px;"></div>
                            <div id="ad-graded-feedback" style="font-size: 0.86rem; color: #354e3e; line-height: 1.5;"></div>
                        </div>

                        <div id="ad-graded-artifacts" style="display: flex; flex-direction: column; gap: 8px; font-size: 0.84rem; color: #183324;"></div>
                    </div>

                    <!-- Active Submission Form (Link / File / Both depending on faculty config) -->
                    <form id="ad-answer-form" onsubmit="submitModalAssignment(event)" style="display: flex; flex-direction: column; gap: 16px;" enctype="multipart/form-data">
                        <div id="ad-mode-notice" style="font-size: 0.8rem; font-weight: 600; color: #4f6657; background: #f7faf7; border: 1px solid #e5ece6; border-radius: 10px; padding: 9px 14px;">
                            Faculty allows Link &amp; File Upload for this assignment.
                        </div>

                        <!-- Link Input Group -->
                        <div id="ad-link-group" style="display: flex; flex-direction: column; gap: 6px;">
                            <label for="ad-github-url" style="font-size: 0.82rem; font-weight: 700; color: #183324;">
                                Submission Link (GitHub, Drive, Portfolio, or Demo URL)
                            </label>
                            <input type="url"
                                   id="ad-github-url"
                                   name="github_url"
                                   placeholder="https://github.com/username/project"
                                   style="width: 100%; padding: 10px 14px; border: 1px solid #d5e2d7; border-radius: 10px; font-size: 0.86rem; color: #183324; outline: none;">
                        </div>

                        <!-- File Upload Group -->
                        <div id="ad-file-group" style="display: flex; flex-direction: column; gap: 8px;">
                            <label for="ad-submission-file" style="font-size: 0.82rem; font-weight: 700; color: #183324;">
                                Upload Answer File
                            </label>
                            <div id="ad-existing-file-row" style="display: none; align-items: center; justify-content: space-between; gap: 10px; background: #eaf5ee; border: 1px solid #cde2d3; border-radius: 10px; padding: 9px 14px; font-size: 0.82rem;">
                                <span style="color: #183324; font-weight: 600;">Current file: <strong id="ad-existing-file-name"></strong></span>
                                <a id="ad-existing-file-link" href="#" style="color: #1c4b32; font-weight: 800; text-decoration: none;">Download</a>
                            </div>
                            <label for="ad-submission-file"
                                   style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 20px 16px; border: 1.5px dashed #bfd3c3; border-radius: 12px; background: #fafcfa; cursor: pointer; text-align: center; transition: border-color 0.15s ease, background 0.15s ease;">
                                <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="#2d6a4f" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                                <span id="ad-file-label-text" style="font-size: 0.84rem; font-weight: 700; color: #1c4b32;">
                                    Click to choose a file to upload
                                </span>
                                <span style="font-size: 0.74rem; color: #627467;">
                                    PDF, DOC/DOCX, PPT/PPTX, ZIP, CSV, JSON, code or images (max 15 MB)
                                </span>
                                <input type="file"
                                       id="ad-submission-file"
                                       name="submission_file"
                                       onchange="updateSelectedFileName(this)"
                                       style="display: none;">
                            </label>
                        </div>

                        <div id="ad-form-error" style="display: none; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 10px; padding: 9px 14px; font-size: 0.82rem; font-weight: 600;"></div>

                        <div style="display: flex; align-items: center; justify-content: flex-end; gap: 10px; padding-top: 4px;">
                            <button type="button" onclick="closeAssignmentModal()"
                                    style="background: #f3f7f4; color: #354e3e; border: 1px solid #dce6dd; border-radius: 9999px; padding: 9px 18px; font-size: 0.83rem; font-weight: 700; cursor: pointer;">
                                Cancel
                            </button>
                            <button type="submit" id="ad-submit-btn"
                                    style="background: #1c4b32; color: #ffffff; border: none; border-radius: 9999px; padding: 10px 24px; font-size: 0.84rem; font-weight: 700; cursor: pointer;">
                                Submit Answer
                            </button>
                        </div>
                    </form>

                </div>

            </div>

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
.assign-modal-tab {
    border: none;
    background: transparent;
    color: #4f6657;
    font-size: 0.83rem;
    font-weight: 700;
    padding: 7px 20px;
    border-radius: 999px;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}
.assign-modal-tab.active {
    background: #1c4b32;
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(28, 75, 50, 0.2);
}
</style>

<script>
const ASSIGN_CSRF_TOKEN = <?= json_encode(\App\Core\Csrf::token()) ?>;
const ASSIGNMENTS_DATA = <?= json_encode($assignList, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

let currentStatusFilter = 'all';
let activeModalAssignment = null;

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
            card.style.display = 'flex';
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

function openAssignmentModal(assignmentId) {
    const item = ASSIGNMENTS_DATA.find(a => String(a.id) === String(assignmentId));
    if (!item) return;
    activeModalAssignment = item;

    document.getElementById('ad-course-code').textContent = item.course_code || '';
    document.getElementById('ad-course-name').textContent = item.course_name || 'Coursework';
    document.getElementById('ad-title').textContent = item.title || 'Assignment';
    document.getElementById('ad-module').textContent = item.module_title || 'Coursework';
    document.getElementById('ad-due').textContent = item.due_formatted || 'No due date';
    document.getElementById('ad-max-score').textContent = (item.max_score || 100) + ' pts';
    document.getElementById('ad-mode-label').textContent = item.submission_mode_label || 'Link & File Upload';

    // Status pill styling
    const stBadge = document.getElementById('ad-status-badge');
    if (item.status === 'graded') {
        stBadge.style.background = '#eaf5ee';
        stBadge.style.color = '#1c4b32';
        const scorePart = item.score !== null ? (item.score + '/' + item.max_score) : 'Graded';
        stBadge.textContent = 'Graded · ' + scorePart + (item.grade ? ' (' + item.grade + ')' : '');
    } else if (item.status === 'submitted') {
        stBadge.style.background = '#e0f2fe';
        stBadge.style.color = '#0369a1';
        stBadge.textContent = 'Submitted';
    } else {
        stBadge.style.background = '#fef3c7';
        stBadge.style.color = '#92400e';
        stBadge.textContent = item.is_overdue ? 'Overdue · Pending' : 'Pending';
    }

    // Question tab content
    document.getElementById('ad-question-text').textContent = item.question_text || item.instructions || '';
    const instrWrap = document.getElementById('ad-instructions-wrap');
    const instrText = document.getElementById('ad-instructions-text');
    if (item.instructions && item.question_text && item.instructions.trim() !== item.question_text.trim()) {
        instrText.textContent = item.instructions;
        instrWrap.style.display = 'block';
    } else {
        instrWrap.style.display = 'none';
    }

    // Answer tab content
    const errBox = document.getElementById('ad-form-error');
    errBox.style.display = 'none';
    errBox.textContent = '';

    const subBanner = document.getElementById('ad-submitted-banner');
    if (item.submitted_at_formatted) {
        subBanner.textContent = 'Submitted on ' + item.submitted_at_formatted + (item.status === 'submitted' ? ' · You may update your answer below before grading.' : '');
        subBanner.style.display = 'block';
    } else {
        subBanner.style.display = 'none';
    }

    const gradedBox = document.getElementById('ad-graded-box');
    const answerForm = document.getElementById('ad-answer-form');

    if (item.status === 'graded') {
        gradedBox.style.display = 'flex';
        answerForm.style.display = 'none';

        const scoreLabel = item.score !== null ? (item.score + ' / ' + item.max_score + ' pts') : 'Evaluated';
        document.getElementById('ad-graded-score').textContent = scoreLabel + (item.grade ? ' · Grade ' + item.grade : '');
        document.getElementById('ad-graded-feedback').textContent = item.feedback || ('Evaluated' + (item.graded_by ? ' by ' + item.graded_by : '') + '.');

        const artifacts = document.getElementById('ad-graded-artifacts');
        artifacts.innerHTML = '';
        if (item.github_url) {
            const p = document.createElement('div');
            p.innerHTML = '<strong>Submitted Link:</strong> ';
            const a = document.createElement('a');
            a.href = item.github_url;
            a.target = '_blank';
            a.rel = 'noopener';
            a.textContent = item.github_url;
            a.style.cssText = 'color: #1c4b32; font-weight: 700; word-break: break-all;';
            p.appendChild(a);
            artifacts.appendChild(p);
        }
        if (item.file_name) {
            const p = document.createElement('div');
            p.innerHTML = '<strong>Submitted File:</strong> ';
            if (item.file_download_url) {
                const a = document.createElement('a');
                a.href = item.file_download_url;
                a.textContent = item.file_name;
                a.style.cssText = 'color: #1c4b32; font-weight: 700;';
                p.appendChild(a);
            } else {
                p.appendChild(document.createTextNode(item.file_name));
            }
            artifacts.appendChild(p);
        }
    } else {
        gradedBox.style.display = 'none';
        answerForm.style.display = 'flex';

        const mode = item.submission_mode || 'both';
        const showLink = (mode === 'link' || mode === 'both');
        const showFile = (mode === 'file' || mode === 'both');

        document.getElementById('ad-link-group').style.display = showLink ? 'flex' : 'none';
        document.getElementById('ad-file-group').style.display = showFile ? 'flex' : 'none';

        const notice = document.getElementById('ad-mode-notice');
        if (mode === 'link') {
            notice.textContent = 'Submission requirement set by faculty: Provide a valid submission link.';
        } else if (mode === 'file') {
            notice.textContent = 'Submission requirement set by faculty: Upload your assignment file.';
        } else {
            notice.textContent = 'Submission requirement set by faculty: Provide a submission link, upload a file, or submit both.';
        }

        const urlInput = document.getElementById('ad-github-url');
        urlInput.value = item.github_url || '';

        const fileInput = document.getElementById('ad-submission-file');
        fileInput.value = '';
        document.getElementById('ad-file-label-text').textContent = 'Click to choose a file to upload';

        const existingFileRow = document.getElementById('ad-existing-file-row');
        if (showFile && item.file_name) {
            document.getElementById('ad-existing-file-name').textContent = item.file_name;
            const dlLink = document.getElementById('ad-existing-file-link');
            if (item.file_download_url) {
                dlLink.href = item.file_download_url;
                dlLink.style.display = 'inline';
            } else {
                dlLink.style.display = 'none';
            }
            existingFileRow.style.display = 'flex';
        } else {
            existingFileRow.style.display = 'none';
        }

        const submitBtn = document.getElementById('ad-submit-btn');
        submitBtn.disabled = false;
        submitBtn.textContent = (item.status === 'submitted') ? 'Update Answer' : 'Submit Answer';
    }

    switchModalTab('question');
    const modal = document.getElementById('assignmentDetailsModal');
    modal.style.display = 'flex';
}

function closeAssignmentModal() {
    document.getElementById('assignmentDetailsModal').style.display = 'none';
    activeModalAssignment = null;
}

function switchModalTab(tab) {
    const qBtn = document.getElementById('tab-btn-question');
    const aBtn = document.getElementById('tab-btn-answer');
    const qPanel = document.getElementById('tab-panel-question');
    const aPanel = document.getElementById('tab-panel-answer');

    if (tab === 'answer') {
        qBtn.classList.remove('active');
        aBtn.classList.add('active');
        qPanel.style.display = 'none';
        aPanel.style.display = 'flex';
    } else {
        aBtn.classList.remove('active');
        qBtn.classList.add('active');
        aPanel.style.display = 'none';
        qPanel.style.display = 'flex';
    }
}

function updateSelectedFileName(input) {
    const label = document.getElementById('ad-file-label-text');
    if (input.files && input.files[0]) {
        const f = input.files[0];
        const kb = Math.max(1, Math.round(f.size / 1024));
        label.textContent = 'Selected: ' + f.name + ' (' + kb + ' KB)';
    } else {
        label.textContent = 'Click to choose a file to upload';
    }
}

function submitModalAssignment(e) {
    e.preventDefault();
    if (!activeModalAssignment) return;

    const btn = document.getElementById('ad-submit-btn');
    const errBox = document.getElementById('ad-form-error');
    const origText = btn.textContent;
    errBox.style.display = 'none';

    const fd = new FormData(e.target);
    fd.append('_csrf', ASSIGN_CSRF_TOKEN);
    fd.append('assignment_id', activeModalAssignment.id);

    btn.disabled = true;
    btn.textContent = 'Submitting...';

    fetch('/student/assignments/submit', {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            errBox.textContent = data.message || 'Submission failed.';
            errBox.style.display = 'block';
            btn.disabled = false;
            btn.textContent = origText;
            return;
        }
        window.location.reload();
    })
    .catch(() => {
        errBox.textContent = 'Network error submitting assignment.';
        errBox.style.display = 'block';
        btn.disabled = false;
        btn.textContent = origText;
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.querySelector('.search-pill-box input');
    if (searchInput) {
        searchInput.addEventListener('input', applyAssignmentFilters);
    }

    const modal = document.getElementById('assignmentDetailsModal');
    if (modal) {
        modal.addEventListener('click', function (ev) {
            if (ev.target === modal) closeAssignmentModal();
        });
    }

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && modal && modal.style.display === 'flex') {
            closeAssignmentModal();
        }
    });
});
</script>
