<?php
/**
 * Kalavanta Edutech - Standalone Online Exam Window (Opened in New Browser Tab)
 * Phases:
 *  - 'details': Exam overview (subject, total marks, duration, negative marking, rules) + Start Exam
 *  - 'runner' : Live timed MCQ assessment runner with question navigator & auto-submit
 *  - 'result' : Completed exam score summary and question-by-question answer review
 */

$examData = $exam ?? [];
$qList = $questions ?? [];
$qCount = (int)($questionCount ?? count($qList));
$phase = $phase ?? 'details';
$neg = (float)($examData['negative_marking'] ?? 0);
$rules = $examData['rules'] ?? [];
$startsFmt = !empty($examData['starts_at']) ? date('M d, Y · g:i A', strtotime((string)$examData['starts_at'])) : 'Open Now';
$endsFmt = !empty($examData['ends_at']) ? date('M d, Y · g:i A', strtotime((string)$examData['ends_at'])) : 'No Fixed Closing';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Online Exam - Kalavanta Edutech') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Newsreader:opsz,wght@6..72,500;6..72,600&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --forest: #1c4b32;
            --forest-dark: #143624;
            --accent: #2d6a4f;
            --mint: #eaf5ee;
            --sage-bg: #f4f7f4;
            --border: #dfe8e0;
            --text-dark: #183324;
            --text-muted: #627467;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--sage-bg);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .exam-topbar {
            background: #ffffff;
            border-bottom: 1px solid var(--border);
            padding: 14px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            position: sticky;
            top: 0;
            z-index: 40;
        }
        .exam-container {
            width: 100%;
            max-width: 1120px;
            margin: 28px auto;
            padding: 0 20px 40px 20px;
            flex: 1;
        }
        .exam-card {
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 22px;
            padding: 26px 30px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.02);
        }
        .spec-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
            gap: 14px;
        }
        .spec-tile {
            background: #f7faf7;
            border: 1px solid #e2ede4;
            border-radius: 14px;
            padding: 14px 16px;
        }
        .spec-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: block;
            margin-bottom: 4px;
        }
        .spec-val {
            font-size: 0.96rem;
            font-weight: 800;
            color: var(--text-dark);
        }
        .runner-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 290px;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 880px) {
            .runner-layout {
                grid-template-columns: 1fr;
            }
        }
        .opt-row {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 14px 16px;
            border: 1.5px solid #e1ebe3;
            border-radius: 14px;
            background: #ffffff;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .opt-row:hover {
            border-color: #9ec5ab;
            background: #f8fcf9;
        }
        .opt-row.selected {
            border-color: var(--forest);
            background: #eaf5ee;
        }
        .q-pal-btn {
            height: 38px;
            border-radius: 10px;
            border: 1px solid #d6e3d8;
            background: #ffffff;
            color: var(--text-dark);
            font-weight: 700;
            font-size: 0.84rem;
            cursor: pointer;
            font-family: inherit;
        }
        .q-pal-btn.answered {
            background: #1c4b32;
            border-color: #1c4b32;
            color: #ffffff;
        }
        .q-pal-btn.flagged {
            background: #fef3c7;
            border-color: #f59e0b;
            color: #92400e;
        }
        .q-pal-btn.current {
            outline: 2.5px solid #2d6a4f;
            outline-offset: 2px;
        }
    </style>
</head>
<body>

    <!-- Top Bar -->
    <header class="exam-topbar">
        <div style="display: flex; align-items: center; gap: 14px; min-width: 0;">
            <img src="/assets/img/logo.png" alt="Kalavanta" style="height: 26px; width: auto; flex-shrink: 0;">
            <span style="width: 1px; height: 22px; background: #dfe8e0;"></span>
            <span style="background: #eaf5ee; color: #1c4b32; font-size: 0.74rem; font-weight: 800; padding: 4px 10px; border-radius: 999px; flex-shrink: 0;">
                <?= htmlspecialchars((string)($examData['subject_code'] ?? 'EXAM')) ?>
            </span>
            <div style="min-width: 0;">
                <div style="font-size: 0.96rem; font-weight: 800; color: #183324; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    <?= htmlspecialchars((string)($examData['title'] ?? 'Online Exam')) ?>
                </div>
                <div style="font-size: 0.74rem; color: #627467; font-weight: 600;">
                    Candidate: <?= htmlspecialchars((string)($student['name'] ?? 'Student')) ?> (<?= htmlspecialchars((string)($student['roll_no'] ?? '')) ?>)
                </div>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 12px; flex-shrink: 0;">
            <?php if ($phase === 'runner'): ?>
                <div id="exam-timer-pill" style="font-family: 'JetBrains Mono', monospace; background: #eaf5ee; border: 1px solid #bfd8c6; color: #1c4b32; font-weight: 800; font-size: 0.95rem; padding: 7px 16px; border-radius: 999px;">
                    --:--
                </div>
                <button type="button" onclick="confirmSubmitExam()" style="background: #1c4b32; color: #ffffff; border: none; border-radius: 999px; padding: 9px 20px; font-size: 0.84rem; font-weight: 700; cursor: pointer;">
                    Finish &amp; Submit
                </button>
            <?php else: ?>
                <button type="button" onclick="window.close()" style="background: #f3f7f4; color: #354e3e; border: 1px solid #d5e2d7; border-radius: 999px; padding: 8px 18px; font-size: 0.82rem; font-weight: 700; cursor: pointer;">
                    Close Window
                </button>
            <?php endif; ?>
        </div>
    </header>

    <div class="exam-container">

        <?php if ($phase === 'details'): ?>
            <!-- ==================================================== -->
            <!-- PHASE 1: EXAM DETAILS, RULES & START EXAM            -->
            <!-- ==================================================== -->
            <div style="display: flex; flex-direction: column; gap: 22px;">

                <!-- Exam Summary Details Card -->
                <div class="exam-card">
                    <div style="display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 14px; margin-bottom: 18px;">
                        <div>
                            <span style="font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; color: #2d6a4f;">
                                Online Examination Briefing
                            </span>
                            <h1 style="font-family: 'Newsreader', serif; font-size: 1.75rem; font-weight: 600; color: #183324; margin: 4px 0 6px 0; line-height: 1.2;">
                                <?= htmlspecialchars((string)$examData['title']) ?>
                            </h1>
                            <?php if (!empty($examData['description'])): ?>
                                <p style="font-size: 0.9rem; color: #53695b; max-width: 780px; line-height: 1.55;">
                                    <?= htmlspecialchars((string)$examData['description']) ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($isUpcoming)): ?>
                            <span style="background: #fef3c7; color: #92400e; font-size: 0.78rem; font-weight: 800; padding: 6px 14px; border-radius: 999px;">Upcoming Window</span>
                        <?php elseif (!empty($isClosed)): ?>
                            <span style="background: #f3f4f6; color: #4b5563; font-size: 0.78rem; font-weight: 800; padding: 6px 14px; border-radius: 999px;">Exam Window Closed</span>
                        <?php else: ?>
                            <span style="background: #dcfce7; color: #15803d; font-size: 0.78rem; font-weight: 800; padding: 6px 14px; border-radius: 999px;">Open for Attempt</span>
                        <?php endif; ?>
                    </div>

                    <!-- Exam Specifications Grid -->
                    <div class="spec-grid">
                        <div class="spec-tile">
                            <span class="spec-label">Subject</span>
                            <span class="spec-val"><?= htmlspecialchars((string)$examData['subject_name']) ?> (<?= htmlspecialchars((string)$examData['subject_code']) ?>)</span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Total Marks</span>
                            <span class="spec-val"><?= number_format((float)$examData['total_marks'], 0) ?> Marks</span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Passing Marks</span>
                            <span class="spec-val"><?= number_format((float)$examData['passing_marks'], 0) ?> Marks</span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Total Questions</span>
                            <span class="spec-val"><?= $qCount ?> MCQs</span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Duration</span>
                            <span class="spec-val"><?= (int)$examData['duration_minutes'] ?> Minutes</span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Negative Marking</span>
                            <span class="spec-val"><?= $neg > 0 ? ('-' . number_format($neg, 2) . ' per wrong') : 'No Negative Marking' ?></span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Window Opens</span>
                            <span class="spec-val" style="font-size: 0.85rem;"><?= htmlspecialchars($startsFmt) ?></span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Window Closes</span>
                            <span class="spec-val" style="font-size: 0.85rem;"><?= htmlspecialchars($endsFmt) ?></span>
                        </div>
                    </div>
                </div>

                <!-- Rules & Regulations Card -->
                <div class="exam-card">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px;">
                        <div style="width: 34px; height: 34px; border-radius: 10px; background: #eaf5ee; color: #1c4b32; display: flex; align-items: center; justify-content: center;">
                            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h2 style="font-size: 1.08rem; font-weight: 800; color: #183324;">Exam Rules &amp; Instructions</h2>
                    </div>

                    <ol style="padding-left: 20px; display: flex; flex-direction: column; gap: 10px; font-size: 0.9rem; color: #354e3e; line-height: 1.55;">
                        <?php foreach ($rules as $rule): ?>
                            <li><?= htmlspecialchars((string)$rule) ?></li>
                        <?php endforeach; ?>
                    </ol>

                    <div id="start-exam-error" style="display: none; margin-top: 16px; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 12px; padding: 10px 14px; font-size: 0.84rem; font-weight: 600;"></div>

                    <!-- Confirmation & Start Exam CTA -->
                    <div style="margin-top: 22px; padding-top: 18px; border-top: 1px solid #e6efe7; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
                        <?php if (empty($isUpcoming) && empty($isClosed) && $qCount > 0): ?>
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 0.88rem; font-weight: 600; color: #183324;">
                                <input type="checkbox" id="acceptRulesCheckbox" style="width: 18px; height: 18px; accent-color: #1c4b32; cursor: pointer;">
                                <span>I have read the subject details, total marks, and agree to follow all exam rules.</span>
                            </label>

                            <button type="button" id="startExamBtn" onclick="launchOnlineExam()"
                                    style="background: #1c4b32; color: #ffffff; border: none; border-radius: 9999px; padding: 12px 28px; font-size: 0.92rem; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(28, 75, 50, 0.2);">
                                <span>Start Exam</span>
                                <span>&rarr;</span>
                            </button>
                        <?php elseif (!empty($isUpcoming)): ?>
                            <div style="font-size: 0.88rem; color: #92400e; font-weight: 700;">
                                Exam opens on <?= htmlspecialchars($startsFmt) ?>. Please return during the scheduled window.
                            </div>
                        <?php elseif (!empty($isClosed)): ?>
                            <div style="font-size: 0.88rem; color: #627467; font-weight: 700;">
                                The examination window closed on <?= htmlspecialchars($endsFmt) ?>.
                            </div>
                        <?php else: ?>
                            <div style="font-size: 0.88rem; color: #627467; font-weight: 700;">
                                Questions are currently being prepared by faculty.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        <?php elseif ($phase === 'runner'): ?>
            <!-- ==================================================== -->
            <!-- PHASE 2: LIVE TIMED EXAM RUNNER                      -->
            <!-- ==================================================== -->
            <div class="runner-layout">
                <!-- Active Question Card -->
                <div class="exam-card">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid #edf2ed;">
                        <span id="run-q-badge" style="font-size: 0.78rem; font-weight: 800; color: #1c4b32; background: #eaf5ee; padding: 4px 12px; border-radius: 999px;">
                            Question 1 of <?= $qCount ?>
                        </span>
                        <span id="run-q-marks" style="font-size: 0.8rem; font-weight: 700; color: #627467;">
                            5 Marks
                        </span>
                    </div>

                    <h2 id="run-q-text" style="font-size: 1.08rem; font-weight: 700; color: #183324; line-height: 1.55; margin-bottom: 18px;"></h2>

                    <div id="run-q-options" style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 22px;"></div>

                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; padding-top: 14px; border-top: 1px solid #edf2ed;">
                        <div style="display: flex; gap: 8px;">
                            <button type="button" onclick="clearCurrentAnswer()" style="background: #f3f7f4; color: #4f6657; border: 1px solid #dce6dd; border-radius: 999px; padding: 8px 14px; font-size: 0.8rem; font-weight: 700; cursor: pointer;">
                                Clear
                            </button>
                            <button type="button" id="run-flag-btn" onclick="toggleFlagQuestion()" style="background: #fefce8; color: #92400e; border: 1px solid #fde68a; border-radius: 999px; padding: 8px 14px; font-size: 0.8rem; font-weight: 700; cursor: pointer;">
                                Mark for Review
                            </button>
                        </div>

                        <div style="display: flex; gap: 10px;">
                            <button type="button" id="run-prev-btn" onclick="goQuestion(-1)" style="background: #ffffff; color: #183324; border: 1px solid #d5e2d7; border-radius: 999px; padding: 9px 18px; font-size: 0.83rem; font-weight: 700; cursor: pointer;">
                                &larr; Previous
                            </button>
                            <button type="button" id="run-next-btn" onclick="goQuestion(1)" style="background: #1c4b32; color: #ffffff; border: none; border-radius: 999px; padding: 9px 20px; font-size: 0.83rem; font-weight: 700; cursor: pointer;">
                                Next &rarr;
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Question Navigator Sidebar -->
                <div class="exam-card" style="padding: 20px;">
                    <h3 style="font-size: 0.92rem; font-weight: 800; color: #183324; margin-bottom: 12px;">
                        Question Navigator
                    </h3>
                    <div id="question-palette" style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-bottom: 16px;"></div>

                    <div style="font-size: 0.76rem; color: #627467; display: flex; flex-direction: column; gap: 6px; padding-top: 12px; border-top: 1px solid #edf2ed;">
                        <div>Answered: <strong id="nav-answered-count" style="color: #1c4b32;">0</strong> / <?= $qCount ?></div>
                        <div>Marked for Review: <strong id="nav-flagged-count" style="color: #b45309;">0</strong></div>
                    </div>

                    <button type="button" onclick="confirmSubmitExam()" style="width: 100%; margin-top: 16px; background: #1c4b32; color: #ffffff; border: none; border-radius: 999px; padding: 10px 18px; font-size: 0.85rem; font-weight: 700; cursor: pointer;">
                        Submit Exam
                    </button>
                </div>
            </div>

        <?php else: ?>
            <!-- ==================================================== -->
            <!-- PHASE 3: RESULT SUMMARY & QUESTION REVIEW            -->
            <!-- ==================================================== -->
            <?php
                $att = $completedAttempt ?? [];
                $scoreVal = (float)($att['score'] ?? 0);
                $totMarksVal = (float)($att['total_marks'] ?: $examData['total_marks'] ?: 100);
                $pctVal = $totMarksVal > 0 ? round(($scoreVal / $totMarksVal) * 100, 1) : 0.0;
                $passed = ($scoreVal >= (float)$examData['passing_marks']);
                $ansMap = $savedAnswers ?? [];
            ?>
            <div style="display: flex; flex-direction: column; gap: 22px;">
                <div class="exam-card">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
                        <div>
                            <span style="display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 0.76rem; font-weight: 800; background: <?= $passed ? '#dcfce7' : '#fee2e2' ?>; color: <?= $passed ? '#15803d' : '#b91c1c' ?>; margin-bottom: 8px;">
                                <?= $passed ? 'Passed Examination' : 'Below Passing Marks' ?>
                            </span>
                            <h1 style="font-family: 'Newsreader', serif; font-size: 1.65rem; font-weight: 600; color: #183324;">
                                <?= htmlspecialchars((string)$examData['title']) ?>
                            </h1>
                            <p style="font-size: 0.86rem; color: #627467; margin-top: 4px;">
                                Submitted on <?= htmlspecialchars(!empty($att['submitted_at']) ? date('M d, Y · g:i A', strtotime((string)$att['submitted_at'] . ' UTC')) : 'Just now') ?>
                                <?= (($att['status'] ?? '') === 'timed_out') ? ' (Auto-submitted on timer expiry)' : '' ?>
                            </p>
                        </div>

                        <div style="text-align: right; background: #f7faf7; border: 1px solid #dfece1; border-radius: 16px; padding: 14px 22px;">
                            <div style="font-size: 0.74rem; color: #627467; font-weight: 700;">Final Score</div>
                            <div style="font-size: 1.85rem; font-weight: 800; color: #1c4b32; line-height: 1.1;">
                                <?= number_format($scoreVal, 1) ?> / <?= number_format($totMarksVal, 0) ?>
                            </div>
                            <div style="font-size: 0.82rem; font-weight: 700; color: #2d6a4f;"><?= number_format($pctVal, 1) ?>%</div>
                        </div>
                    </div>

                    <div class="spec-grid" style="margin-top: 18px;">
                        <div class="spec-tile">
                            <span class="spec-label">Correct Answers</span>
                            <span class="spec-val" style="color: #15803d;"><?= (int)($att['correct_count'] ?? 0) ?></span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Wrong Answers</span>
                            <span class="spec-val" style="color: #b91c1c;"><?= (int)($att['wrong_count'] ?? 0) ?></span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Passing Requirement</span>
                            <span class="spec-val"><?= number_format((float)$examData['passing_marks'], 0) ?> Marks</span>
                        </div>
                        <div class="spec-tile">
                            <span class="spec-label">Total Questions</span>
                            <span class="spec-val"><?= $qCount ?></span>
                        </div>
                    </div>
                </div>

                <!-- Answer Key Review -->
                <div class="exam-card" style="display: flex; flex-direction: column; gap: 14px;">
                    <h2 style="font-size: 1.05rem; font-weight: 800; color: #183324;">Answer Review</h2>
                    <?php foreach ($qList as $idx => $q): ?>
                        <?php
                            $qid = (string)$q['id'];
                            $chosen = strtoupper((string)($ansMap[$qid] ?? ''));
                            $correct = strtoupper((string)($q['correct_option'] ?? ''));
                            $isCorrect = ($chosen !== '' && $chosen === $correct);
                        ?>
                        <div style="border: 1px solid <?= $isCorrect ? '#cfe5d5' : '#f1d4d4' ?>; background: <?= $isCorrect ? '#f8fcf9' : '#fffafa' ?>; border-radius: 14px; padding: 16px 18px;">
                            <div style="display: flex; justify-content: space-between; gap: 10px; margin-bottom: 6px;">
                                <span style="font-size: 0.76rem; font-weight: 800; color: #4f6657;">Question <?= $idx + 1 ?> · <?= number_format((float)$q['marks'], 0) ?> pts</span>
                                <span style="font-size: 0.76rem; font-weight: 800; color: <?= $isCorrect ? '#15803d' : '#b91c1c' ?>;">
                                    <?= $chosen === '' ? 'Unanswered' : ($isCorrect ? 'Correct' : 'Incorrect') ?>
                                </span>
                            </div>
                            <div style="font-size: 0.94rem; font-weight: 700; color: #183324; margin-bottom: 8px;">
                                <?= htmlspecialchars($q['question_text']) ?>
                            </div>
                            <div style="font-size: 0.82rem; color: #354e3e; display: flex; gap: 18px; flex-wrap: wrap;">
                                <span>Your Answer: <strong><?= $chosen !== '' ? htmlspecialchars($chosen) : '—' ?></strong></span>
                                <span>Correct Answer: <strong style="color: #15803d;"><?= htmlspecialchars($correct) ?></strong></span>
                            </div>
                            <?php if (!empty($q['explanation'])): ?>
                                <div style="font-size: 0.8rem; color: #4f6657; margin-top: 6px; padding-top: 6px; border-top: 1px solid rgba(0,0,0,0.06);">
                                    <strong>Explanation:</strong> <?= htmlspecialchars($q['explanation']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>

<script>
const EXAM_CSRF = <?= json_encode(\App\Core\Csrf::token()) ?>;
const EXAM_ID = <?= (int)($examData['id'] ?? 0) ?>;
const EXAM_PHASE = <?= json_encode($phase) ?>;

<?php if ($phase === 'details'): ?>
function launchOnlineExam() {
    const chk = document.getElementById('acceptRulesCheckbox');
    const err = document.getElementById('start-exam-error');
    const btn = document.getElementById('startExamBtn');
    err.style.display = 'none';

    if (!chk || !chk.checked) {
        err.textContent = 'Please check the confirmation box above before starting the exam.';
        err.style.display = 'block';
        return;
    }

    btn.disabled = true;
    btn.innerHTML = 'Starting Exam...';

    const fd = new FormData();
    fd.append('_csrf', EXAM_CSRF);
    fd.append('exam_id', String(EXAM_ID));
    fd.append('accepted_rules', '1');

    fetch('/student/online-exams/start', {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            err.textContent = data.message || 'Could not launch exam.';
            err.style.display = 'block';
            btn.disabled = false;
            btn.innerHTML = '<span>Start Exam</span><span>&rarr;</span>';
            return;
        }
        window.location.reload();
    })
    .catch(() => {
        err.textContent = 'Network error starting exam.';
        err.style.display = 'block';
        btn.disabled = false;
        btn.innerHTML = '<span>Start Exam</span><span>&rarr;</span>';
    });
}
<?php elseif ($phase === 'runner'): ?>
const ATTEMPT_ID = <?= (int)($activeAttempt['id'] ?? 0) ?>;
const QUESTIONS = <?= json_encode($qList, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const answers = <?= json_encode((object)$savedAnswers) ?>;
const flagged = {};
let currentIdx = 0;
let remainingSec = <?= (int)$remainingSeconds ?>;
let tabSwitches = 0;
let submitting = false;

function formatTimer(sec) {
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
}

function updateTimer() {
    const el = document.getElementById('exam-timer-pill');
    if (el) {
        el.textContent = formatTimer(Math.max(0, remainingSec));
        if (remainingSec <= 300) {
            el.style.background = '#fee2e2';
            el.style.borderColor = '#fecaca';
            el.style.color = '#b91c1c';
        }
    }
    if (remainingSec <= 0 && !submitting) {
        submitExamNow('timed_out');
        return;
    }
    remainingSec--;
}

function renderPalette() {
    const container = document.getElementById('question-palette');
    container.innerHTML = '';
    let ansCount = 0;
    let flagCount = 0;

    QUESTIONS.forEach((q, idx) => {
        const qid = String(q.id);
        const isAns = Boolean(answers[qid]);
        const isFlag = Boolean(flagged[qid]);
        if (isAns) ansCount++;
        if (isFlag) flagCount++;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = String(idx + 1);
        btn.className = 'q-pal-btn'
            + (isFlag ? ' flagged' : (isAns ? ' answered' : ''))
            + (idx === currentIdx ? ' current' : '');
        btn.onclick = () => {
            currentIdx = idx;
            renderQuestion();
        };
        container.appendChild(btn);
    });

    document.getElementById('nav-answered-count').textContent = String(ansCount);
    document.getElementById('nav-flagged-count').textContent = String(flagCount);
}

function renderQuestion() {
    const q = QUESTIONS[currentIdx];
    if (!q) return;
    const qid = String(q.id);

    document.getElementById('run-q-badge').textContent = 'Question ' + (currentIdx + 1) + ' of ' + QUESTIONS.length;
    document.getElementById('run-q-marks').textContent = Number(q.marks) + ' Marks';
    document.getElementById('run-q-text').textContent = q.question_text;

    const flagBtn = document.getElementById('run-flag-btn');
    flagBtn.textContent = flagged[qid] ? 'Unmark Review' : 'Mark for Review';

    document.getElementById('run-prev-btn').disabled = (currentIdx === 0);
    document.getElementById('run-next-btn').disabled = (currentIdx === QUESTIONS.length - 1);

    const optBox = document.getElementById('run-q-options');
    optBox.innerHTML = '';

    (q.options || []).forEach(opt => {
        const key = String(opt.key || '');
        const isSel = answers[qid] === key;
        const row = document.createElement('label');
        row.className = 'opt-row' + (isSel ? ' selected' : '');

        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'q_choice';
        radio.value = key;
        radio.checked = isSel;
        radio.style.cssText = 'margin-top: 3px; accent-color: #1c4b32; width: 17px; height: 17px; flex-shrink: 0;';
        radio.onchange = () => {
            answers[qid] = key;
            renderQuestion();
            persistAnswers();
        };

        const badge = document.createElement('strong');
        badge.textContent = key + '.';
        badge.style.cssText = 'color: #1c4b32; font-size: 0.9rem; flex-shrink: 0;';

        const txt = document.createElement('span');
        txt.textContent = opt.text || '';
        txt.style.cssText = 'font-size: 0.92rem; color: #183324; line-height: 1.45;';

        row.appendChild(radio);
        row.appendChild(badge);
        row.appendChild(txt);
        optBox.appendChild(row);
    });

    renderPalette();
}

function goQuestion(delta) {
    const next = currentIdx + delta;
    if (next >= 0 && next < QUESTIONS.length) {
        currentIdx = next;
        renderQuestion();
    }
}

function clearCurrentAnswer() {
    const q = QUESTIONS[currentIdx];
    if (!q) return;
    delete answers[String(q.id)];
    renderQuestion();
    persistAnswers();
}

function toggleFlagQuestion() {
    const q = QUESTIONS[currentIdx];
    if (!q) return;
    const qid = String(q.id);
    flagged[qid] = !flagged[qid];
    renderQuestion();
}

function persistAnswers() {
    const fd = new FormData();
    fd.append('_csrf', EXAM_CSRF);
    fd.append('attempt_id', String(ATTEMPT_ID));
    fd.append('answers_json', JSON.stringify(answers));
    fd.append('tab_switches', String(tabSwitches));

    fetch('/student/online-exams/save-answer', {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: fd
    })
    .then(r => r.json())
    .then(d => {
        if (d && d.timed_out) {
            window.location.reload();
        }
    })
    .catch(() => {});
}

function confirmSubmitExam() {
    const answered = Object.keys(answers).length;
    if (!confirm(`You have answered ${answered} of ${QUESTIONS.length} questions. Submit exam now?`)) {
        return;
    }
    submitExamNow('submitted');
}

function submitExamNow(reason) {
    if (submitting) return;
    submitting = true;

    const fd = new FormData();
    fd.append('_csrf', EXAM_CSRF);
    fd.append('attempt_id', String(ATTEMPT_ID));
    fd.append('answers_json', JSON.stringify(answers));
    fd.append('reason', reason || 'submitted');
    fd.append('tab_switches', String(tabSwitches));

    fetch('/student/online-exams/submit', {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.redirect) {
            window.location.href = data.redirect;
        } else {
            window.location.reload();
        }
    })
    .catch(() => {
        submitting = false;
        alert('Failed to submit exam. Please check connection and retry.');
    });
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        tabSwitches++;
        persistAnswers();
    }
});

renderQuestion();
updateTimer();
setInterval(updateTimer, 1000);
<?php endif; ?>
</script>

</body>
</html>
