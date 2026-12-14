<?php
/**
 * Kalavanta Edutech - Dedicated Module Learning Workspace (New Browser Tab)
 * Displays all lessons, syllabus content, assignments, terminal commands, and DB-backed completion tracking.
 */
$courseCode = $course['code'] ?? 'CYB-401';
$courseName = $course['name'] ?? 'Course Curriculum';
$modNumber = (int)($activeModule['number'] ?? 1);
$modTitle = $activeModule['title'] ?? 'Module';
$modSubtitle = $activeModule['subtitle'] ?? '';
$lessons = $activeModule['lessons'] ?? [];
$assignment = $activeModule['assignment'] ?? null;

$initialIdx = 0;
if (!empty($initialLessonCode)) {
    foreach ($lessons as $idx => $l) {
        if ((string)($l['code'] ?? '') === (string)$initialLessonCode) {
            $initialIdx = $idx;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? ($modTitle . ' - Kalavanta Edutech')) ?></title>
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

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--sage-bg);
            color: var(--text-dark);
            height: 100vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .font-serif {
            font-family: 'Newsreader', serif;
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }

        /* Sticky Top Player Bar */
        .ws-topbar {
            height: 64px;
            min-height: 64px;
            background: var(--forest);
            color: #ffffff;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
            z-index: 20;
        }

        .ws-brand-left {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
        }

        .ws-back-pill {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
            text-decoration: none;
            font-size: 0.78rem;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.22);
            white-space: nowrap;
            transition: background 0.15s;
        }
        .ws-back-pill:hover {
            background: rgba(255, 255, 255, 0.24);
        }

        .ws-course-badge {
            background: #2d6a4f;
            border: 1px solid rgba(255, 255, 255, 0.25);
            font-size: 0.72rem;
            font-weight: 800;
            padding: 3px 9px;
            border-radius: 6px;
            letter-spacing: 0.4px;
            flex-shrink: 0;
        }

        .ws-title-stack {
            min-width: 0;
        }
        .ws-title-stack h1 {
            font-size: 0.98rem;
            font-weight: 700;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
        }
        .ws-title-stack p {
            font-size: 0.74rem;
            color: #c4decb;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ws-topbar-right {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-shrink: 0;
        }

        .ws-mod-switcher {
            display: flex;
            align-items: center;
            gap: 5px;
            background: rgba(0, 0, 0, 0.18);
            padding: 4px;
            border-radius: 999px;
        }
        .ws-mod-tab {
            color: #cfe4d4;
            text-decoration: none;
            font-size: 0.74rem;
            font-weight: 700;
            padding: 4px 11px;
            border-radius: 999px;
            transition: all 0.15s;
        }
        .ws-mod-tab:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.12);
        }
        .ws-mod-tab.active {
            background: #ffffff;
            color: var(--forest);
        }

        .ws-progress-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            background: rgba(255, 255, 255, 0.12);
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
        }
        .ws-progress-track {
            width: 84px;
            height: 6px;
            background: rgba(255, 255, 255, 0.25);
            border-radius: 999px;
            overflow: hidden;
        }
        .ws-progress-fill {
            height: 100%;
            background: #86efac;
            border-radius: 999px;
            transition: width 0.3s ease;
        }

        /* Main Split Layout */
        .ws-body {
            display: flex;
            flex: 1;
            min-height: 0;
            overflow: hidden;
        }

        /* Left Sidebar: All Module Lessons */
        .ws-sidebar {
            width: 345px;
            min-width: 345px;
            background: #f5f8f5;
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .ws-sidebar-header {
            padding: 16px 18px 12px 18px;
            border-bottom: 1px solid var(--border);
            background: #eef4ef;
        }
        .ws-sidebar-header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .ws-sidebar-label {
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #46604e;
        }
        .ws-lesson-count {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--forest);
            background: #dbead9;
            padding: 2px 8px;
            border-radius: 999px;
        }

        .ws-search-input {
            width: 100%;
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid #d0ded2;
            background: #ffffff;
            font-size: 0.82rem;
            color: var(--text-dark);
            outline: none;
            font-family: inherit;
        }
        .ws-search-input:focus {
            border-color: var(--accent);
        }

        .ws-lessons-list {
            flex: 1;
            overflow-y: auto;
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .ws-lesson-item {
            padding: 11px 13px;
            border-radius: 12px;
            background: #ffffff;
            border: 1px solid #e3ebe4;
            cursor: pointer;
            transition: all 0.15s ease;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .ws-lesson-item:hover {
            border-color: #b7d2bc;
            background: #fbfdfb;
        }
        .ws-lesson-item.active {
            background: var(--forest);
            border-color: var(--forest);
            color: #ffffff;
            box-shadow: 0 3px 10px rgba(28, 75, 50, 0.22);
        }

        .ws-status-dot {
            width: 19px;
            height: 19px;
            min-width: 19px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            font-weight: 800;
            margin-top: 2px;
            border: 1.5px solid #b6cab9;
            color: transparent;
            background: transparent;
        }
        .ws-status-dot.done {
            background: #2d6a4f;
            border-color: #2d6a4f;
            color: #ffffff;
        }
        .ws-lesson-item.active .ws-status-dot.done {
            background: #86efac;
            border-color: #86efac;
            color: var(--forest-dark);
        }
        .ws-lesson-item.active .ws-status-dot:not(.done) {
            border-color: rgba(255, 255, 255, 0.45);
        }

        /* Right Content Area */
        .ws-main {
            flex: 1;
            overflow-y: auto;
            background: #ffffff;
            display: flex;
            flex-direction: column;
        }

        .ws-content-inner {
            max-width: 920px;
            width: 100%;
            margin: 0 auto;
            padding: 32px 40px 44px 40px;
            flex: 1;
        }

        .ws-lesson-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 16px;
            padding-bottom: 20px;
            margin-bottom: 26px;
            border-bottom: 1px solid #ebf1ec;
        }

        .ws-code-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.76rem;
            font-weight: 800;
            color: var(--forest);
            background: var(--mint);
            padding: 4px 11px;
            border-radius: 999px;
            margin-bottom: 10px;
        }

        .ws-lesson-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: var(--text-dark);
            line-height: 1.25;
        }

        .ws-complete-btn {
            padding: 10px 20px;
            border-radius: 999px;
            border: 1px solid #cbe0cf;
            background: var(--mint);
            color: var(--forest);
            font-weight: 700;
            font-size: 0.84rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-family: inherit;
            transition: all 0.15s ease;
        }
        .ws-complete-btn:hover {
            background: #d8eddf;
        }
        .ws-complete-btn.is-done {
            background: var(--forest);
            color: #ffffff;
            border-color: var(--forest);
        }

        .ws-section-card {
            margin-bottom: 24px;
        }
        .ws-section-label {
            font-size: 0.78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #4b6553;
            margin-bottom: 10px;
        }
        .ws-summary-box {
            background: #fafcfa;
            border: 1px solid #e7efe8;
            border-left: 4px solid var(--forest);
            border-radius: 0 14px 14px 0;
            padding: 16px 20px;
            font-size: 0.94rem;
            line-height: 1.68;
            color: #2c4333;
        }

        .ws-points-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .ws-points-list li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: #fbfdfb;
            border: 1px solid #edf3ee;
            padding: 12px 16px;
            border-radius: 12px;
            font-size: 0.88rem;
            line-height: 1.5;
            color: #294131;
        }

        .ws-terminal {
            background: #141e17;
            border-radius: 14px;
            padding: 16px 20px;
            border: 1px solid #243729;
            font-family: 'JetBrains Mono', Consolas, monospace;
            font-size: 0.83rem;
            color: #cbe7d3;
            overflow-x: auto;
        }

        .ws-lab-box {
            background: #eef6f0;
            border: 1px solid #cfe4d3;
            border-radius: 16px;
            padding: 18px 22px;
            margin-bottom: 24px;
        }

        .ws-assignment-card {
            background: #fbf8f0;
            border: 1px solid #eadfc2;
            border-radius: 16px;
            padding: 18px 22px;
            margin-bottom: 24px;
        }

        .ws-footer-nav {
            border-top: 1px solid var(--border);
            background: #fafcfa;
            padding: 16px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
        }
        .ws-nav-btn {
            padding: 9px 20px;
            border-radius: 999px;
            font-size: 0.84rem;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            border: 1px solid #cfe0d2;
            background: #ffffff;
            color: var(--forest);
            transition: all 0.15s;
        }
        .ws-nav-btn:hover:not(:disabled) {
            background: var(--mint);
        }
        .ws-nav-btn.primary {
            background: var(--forest);
            color: #ffffff;
            border-color: var(--forest);
        }
        .ws-nav-btn.primary:hover:not(:disabled) {
            background: var(--forest-dark);
        }
        .ws-nav-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        @media (max-width: 900px) {
            body { height: auto; overflow: auto; }
            .ws-body { flex-direction: column; overflow: visible; }
            .ws-sidebar { width: 100%; min-width: 0; max-height: 360px; border-right: none; border-bottom: 1px solid var(--border); }
            .ws-content-inner { padding: 22px 20px; }
            .ws-footer-nav { padding: 14px 20px; }
            .ws-mod-switcher { display: none; }
        }
    </style>
</head>
<body>

    <!-- Top Learning Player Header -->
    <header class="ws-topbar">
        <div class="ws-brand-left">
            <a href="/student/curriculum?course=<?= urlencode($courseCode) ?>" class="ws-back-pill">&larr; Back to Course</a>
            <span class="ws-course-badge"><?= htmlspecialchars($courseCode) ?></span>
            <div class="ws-title-stack">
                <h1><?= htmlspecialchars($modTitle) ?></h1>
                <p><?= htmlspecialchars($courseName) ?><?= $modSubtitle ? ' · ' . htmlspecialchars($modSubtitle) : '' ?></p>
            </div>
        </div>

        <div class="ws-topbar-right">
            <!-- Quick Module Switcher -->
            <div class="ws-mod-switcher">
                <?php foreach ($modules as $m): 
                    $mNum = (int)($m['number'] ?? 1);
                    $isCurMod = ($mNum === $modNumber);
                ?>
                    <a href="/student/curriculum/module?course=<?= urlencode($courseCode) ?>&module=<?= $mNum ?>"
                       class="ws-mod-tab <?= $isCurMod ? 'active' : '' ?>"
                       title="<?= htmlspecialchars($m['title'] ?? '') ?>">
                        M<?= $mNum ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Live Module Progress -->
            <div class="ws-progress-wrap">
                <span id="ws-mod-prog-label">0 / <?= count($lessons) ?></span>
                <div class="ws-progress-track">
                    <div id="ws-mod-prog-fill" class="ws-progress-fill" style="width: 0%;"></div>
                </div>
                <span id="ws-mod-prog-pct">0%</span>
            </div>
        </div>
    </header>

    <!-- Main Split Workspace -->
    <div class="ws-body">

        <!-- Left Sidebar: Scrollable Lessons List -->
        <aside class="ws-sidebar">
            <div class="ws-sidebar-header">
                <div class="ws-sidebar-header-top">
                    <span class="ws-sidebar-label">Module Syllabus</span>
                    <span class="ws-lesson-count"><?= count($lessons) ?> Lessons</span>
                </div>
                <input type="text" id="ws-lesson-search" class="ws-search-input" placeholder="Filter lessons by week or topic...">
            </div>

            <div id="ws-lessons-list" class="ws-lessons-list">
                <!-- Populated by JS -->
            </div>
        </aside>

        <!-- Right Reading & Practice Pane -->
        <main class="ws-main">
            <div class="ws-content-inner">

                <div class="ws-lesson-header">
                    <div style="flex: 1; min-width: 240px;">
                        <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
                            <span id="ws-lesson-code" class="ws-code-pill" style="margin-bottom: 0;">Lesson</span>
                            <span id="ws-lesson-duration" style="font-size: 0.76rem; font-weight: 700; color: var(--text-muted); background: #f1f5f2; padding: 4px 11px; border-radius: 999px;">
                                Unspecified
                            </span>
                        </div>
                        <h2 id="ws-lesson-title" class="ws-lesson-title font-serif">Loading lesson...</h2>
                    </div>

                    <button type="button" id="ws-complete-btn" class="ws-complete-btn" onclick="toggleCurrentLesson()">
                        <span id="ws-complete-icon">✓</span>
                        <span id="ws-complete-text">Mark Lesson as Completed</span>
                    </button>
                </div>

                <!-- Attached Study Notes File Banner (when notes_file exists in DB) -->
                <div id="ws-notes-banner" style="display: none; background: #eef6ff; border: 1px solid #cce0f5; border-radius: 12px; padding: 12px 16px; margin-bottom: 22px; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 10px; font-size: 0.85rem; color: #1e3a5f; font-weight: 600;">
                        <span>📄</span>
                        <span>Study Notes Resource: <strong id="ws-notes-filename"></strong></span>
                    </div>
                    <a id="ws-notes-download" href="#" style="display: none; padding: 7px 14px; border-radius: 999px; background: #1c4b32; color: #ffffff; font-size: 0.78rem; font-weight: 700; text-decoration: none;">
                        Download Resource
                    </a>
                    <span id="ws-notes-pending" style="display: none; padding: 4px 10px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 0.74rem; font-weight: 700;">
                        Pending Faculty Upload
                    </span>
                </div>

                <!-- Concept Summary -->
                <div class="ws-section-card">
                    <h3 class="ws-section-label">Concept Overview & Study Notes</h3>
                    <div id="ws-lesson-summary" class="ws-summary-box"></div>
                </div>

                <!-- Key Learning Takeaways -->
                <div class="ws-section-card" id="ws-points-section">
                    <h3 class="ws-section-label">Key Learning Takeaways</h3>
                    <ul id="ws-lesson-points" class="ws-points-list"></ul>
                </div>

                <!-- Reference Command Guide (only shown if lesson has commands) -->
                <div class="ws-section-card" id="ws-commands-section" style="display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <h3 class="ws-section-label" style="margin-bottom: 0;">Reference Command Guide (Static Syntax)</h3>
                        <button type="button" id="ws-copy-btn" onclick="copyWorkspaceCommand()" style="background: var(--mint); border: 1px solid #cfe2d2; border-radius: 8px; padding: 4px 12px; font-size: 0.74rem; font-weight: 700; color: var(--forest); cursor: pointer; font-family: inherit;">
                            Copy Command
                        </button>
                    </div>
                    <div class="ws-terminal">
                        <div style="display: flex; gap: 6px; margin-bottom: 10px; opacity: 0.65;">
                            <span style="width: 10px; height: 10px; border-radius: 50%; background: #ff5f56; display: inline-block;"></span>
                            <span style="width: 10px; height: 10px; border-radius: 50%; background: #ffbd2e; display: inline-block;"></span>
                            <span style="width: 10px; height: 10px; border-radius: 50%; background: #27c93f; display: inline-block;"></span>
                            <span style="font-size: 0.68rem; color: #718576; margin-left: 6px;">reference — study syntax guide (not an interactive shell)</span>
                        </div>
                        <pre id="ws-lesson-commands" style="margin: 0; white-space: pre-wrap; word-break: break-word; line-height: 1.55;"></pre>
                    </div>
                </div>

                <!-- Guided Learning Exercise -->
                <div class="ws-lab-box">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="#1c4b32" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                            </svg>
                            <h3 style="font-size: 0.88rem; font-weight: 800; color: var(--text-dark); margin: 0;">Guided Learning Exercise</h3>
                        </div>
                        <a id="ws-external-lab-link" href="#" target="_blank" rel="noopener" style="display: none; padding: 6px 14px; border-radius: 999px; background: #1c4b32; color: #ffffff; font-size: 0.76rem; font-weight: 700; text-decoration: none;">
                            Launch Lab Environment &rarr;
                        </a>
                    </div>
                    <p id="ws-lesson-lab" style="font-size: 0.88rem; color: #2b4534; line-height: 1.55; margin: 0;"></p>
                </div>

                <!-- Module Capstone / Assessment Assignment (from groott_o1_content.assignments) -->
                <?php if (!empty($assignment)): ?>
                    <div class="ws-assignment-card">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; margin-bottom: 8px;">
                            <div>
                                <span style="font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; color: #854d0e; background: #fef3c7; padding: 2px 8px; border-radius: 6px;">Module Assignment & Exam</span>
                                <h4 style="font-size: 1rem; font-weight: 800; color: #451a03; margin: 6px 0 0 0;">
                                    <?= htmlspecialchars($assignment['title']) ?>
                                </h4>
                            </div>
                            <div style="text-align: right; font-size: 0.78rem; font-weight: 700; color: #78350f;">
                                <?php if (!empty($assignment['due_date'])): ?>
                                    <div>Due: <?= htmlspecialchars(date('M d, Y', strtotime($assignment['due_date']))) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($assignment['max_score'])): ?>
                                    <div>Max Score: <?= (int)$assignment['max_score'] ?> pts</div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <p style="font-size: 0.86rem; color: #5c3d1e; line-height: 1.55; margin: 0;">
                            <?= htmlspecialchars($assignment['instructions'] ?? '') ?>
                        </p>
                    </div>
                <?php endif; ?>

            </div>

            <!-- Footer Previous / Next Bar -->
            <footer class="ws-footer-nav">
                <button type="button" id="ws-prev-btn" class="ws-nav-btn" onclick="navigateLesson(-1)">
                    &larr; Previous Lesson
                </button>
                <span id="ws-pager-status" style="font-size: 0.8rem; font-weight: 600; color: var(--text-muted);">
                    Lesson 1 of <?= count($lessons) ?>
                </span>
                <button type="button" id="ws-next-btn" class="ws-nav-btn primary" onclick="navigateLesson(1)">
                    Next Lesson &rarr;
                </button>
            </footer>
        </main>

    </div>

    <script>
    const WS_COURSE_CODE = <?= json_encode($courseCode) ?>;
    const WS_CSRF_TOKEN  = <?= json_encode(\App\Core\Csrf::token()) ?>;
    const WS_LESSONS     = <?= json_encode($lessons, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    let activeIdx        = <?= (int)$initialIdx ?>;
    let searchFilter     = '';

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, m => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        }[m]));
    }

    function updateModuleProgress() {
        const total = WS_LESSONS.length;
        const done = WS_LESSONS.filter(l => l.status === 'completed').length;
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;

        document.getElementById('ws-mod-prog-label').textContent = `${done} / ${total}`;
        document.getElementById('ws-mod-prog-fill').style.width = `${pct}%`;
        document.getElementById('ws-mod-prog-pct').textContent = `${pct}%`;
    }

    function renderLessonsSidebar() {
        const container = document.getElementById('ws-lessons-list');
        container.innerHTML = '';

        const q = searchFilter.toLowerCase().trim();
        let matchCount = 0;

        WS_LESSONS.forEach((l, idx) => {
            const codeBadge = l.display_code || l.code || String(idx + 1);
            const titleText = l.title || '';
            if (q && !titleText.toLowerCase().includes(q) && !codeBadge.toLowerCase().includes(q)) {
                return;
            }
            matchCount++;

            const isActive = (idx === activeIdx);
            const isDone = (l.status === 'completed');

            const item = document.createElement('div');
            item.className = 'ws-lesson-item' + (isActive ? ' active' : '');
            item.innerHTML = `
                <div class="ws-status-dot ${isDone ? 'done' : ''}">${isDone ? '✓' : ''}</div>
                <div style="flex: 1; min-width: 0;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 3px;">
                        <span style="font-size: 0.7rem; font-weight: 800; ${isActive ? 'color: #a8d5b5;' : 'color: #5a7061;'}">${escapeHtml(codeBadge)}</span>
                        <span style="font-size: 0.68rem; ${isActive ? 'color: #c4decb;' : 'color: #7a8d80;'}">${escapeHtml(l.duration || '')}</span>
                    </div>
                    <div style="font-size: 0.82rem; font-weight: 600; line-height: 1.3; ${isActive ? 'color: #ffffff;' : 'color: #183324;'}">
                        ${escapeHtml(titleText)}
                    </div>
                </div>
            `;
            item.onclick = () => {
                activeIdx = idx;
                renderLessonsSidebar();
                renderActiveLesson();
            };
            container.appendChild(item);
        });

        if (matchCount === 0) {
            container.innerHTML = `<div style="text-align: center; padding: 32px 16px; color: #627467; font-size: 0.84rem;">No lessons match "${escapeHtml(searchFilter)}".</div>`;
        }
    }

    function renderActiveLesson() {
        const lesson = WS_LESSONS[activeIdx];
        if (!lesson) return;

        const codeBadge = lesson.display_code || lesson.code;
        document.getElementById('ws-lesson-code').textContent = 'Lesson ' + codeBadge;
        document.getElementById('ws-lesson-duration').textContent = lesson.duration || 'Unspecified';
        document.getElementById('ws-lesson-title').textContent = lesson.title || '';
        document.getElementById('ws-lesson-summary').textContent = lesson.summary || '';

        // Notes file banner + secure download link
        const notesBanner = document.getElementById('ws-notes-banner');
        const notesDl = document.getElementById('ws-notes-download');
        const notesPend = document.getElementById('ws-notes-pending');
        if (lesson.notes_file) {
            document.getElementById('ws-notes-filename').textContent = lesson.notes_file;
            if (lesson.notes_available && lesson.notes_download_url) {
                notesDl.href = lesson.notes_download_url;
                notesDl.style.display = 'inline-block';
                notesPend.style.display = 'none';
            } else {
                notesDl.style.display = 'none';
                notesPend.style.display = 'inline-block';
            }
            notesBanner.style.display = 'flex';
        } else {
            notesBanner.style.display = 'none';
        }

        // Key points
        const pointsSec = document.getElementById('ws-points-section');
        const pointsList = document.getElementById('ws-lesson-points');
        pointsList.innerHTML = '';
        const pts = lesson.key_points || [];
        if (pts.length > 0) {
            pointsSec.style.display = 'block';
            pts.forEach(pt => {
                const li = document.createElement('li');
                li.innerHTML = `<span style="color: #2d6a4f; font-weight: 800;">•</span><span>${escapeHtml(pt)}</span>`;
                pointsList.appendChild(li);
            });
        } else {
            pointsSec.style.display = 'none';
        }

        // Terminal commands
        const cmdSec = document.getElementById('ws-commands-section');
        if (lesson.commands && lesson.commands.trim() !== '') {
            document.getElementById('ws-lesson-commands').textContent = lesson.commands;
            cmdSec.style.display = 'block';
        } else {
            cmdSec.style.display = 'none';
        }

        // Lab instructions & external lab URL (if configured)
        document.getElementById('ws-lesson-lab').textContent = lesson.lab_instructions || 'Review the lecture material and complete the guided learning exercise.';
        const extLabLink = document.getElementById('ws-external-lab-link');
        if (extLabLink) {
            if (lesson.has_virtual_lab && lesson.lab_url) {
                extLabLink.href = lesson.lab_url;
                extLabLink.style.display = 'inline-block';
            } else {
                extLabLink.style.display = 'none';
            }
        }

        // Completion button state
        const isDone = (lesson.status === 'completed');
        const btn = document.getElementById('ws-complete-btn');
        const btnText = document.getElementById('ws-complete-text');
        if (isDone) {
            btn.classList.add('is-done');
            btnText.textContent = 'Completed ✓';
        } else {
            btn.classList.remove('is-done');
            btnText.textContent = 'Mark Lesson as Completed';
        }

        // Footer pager
        document.getElementById('ws-pager-status').textContent = `Lesson ${activeIdx + 1} of ${WS_LESSONS.length}`;
        document.getElementById('ws-prev-btn').disabled = (activeIdx <= 0);
        document.getElementById('ws-next-btn').disabled = (activeIdx >= WS_LESSONS.length - 1);

        // Sync active lesson in URL cleanly without reloading
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('lesson', lesson.code);
            history.replaceState(null, '', url.toString());
        } catch (e) {}
    }

    function navigateLesson(delta) {
        flushStudyTime(false);
        const nextIdx = activeIdx + delta;
        if (nextIdx >= 0 && nextIdx < WS_LESSONS.length) {
            activeIdx = nextIdx;
            renderLessonsSidebar();
            renderActiveLesson();
            document.querySelector('.ws-main')?.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    function toggleCurrentLesson() {
        const lesson = WS_LESSONS[activeIdx];
        if (!lesson) return;

        const newStatus = (lesson.status === 'completed') ? 'in_progress' : 'completed';
        const btn = document.getElementById('ws-complete-btn');
        const btnText = document.getElementById('ws-complete-text');
        btn.disabled = true;
        btnText.textContent = 'Saving...';

        const formData = new FormData();
        formData.append('_csrf', WS_CSRF_TOKEN);
        formData.append('course_code', WS_COURSE_CODE);
        formData.append('lesson_code', lesson.code);
        formData.append('status', newStatus);

        fetch('/student/courses/lesson-status', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (!data.success) {
                alert(data.message || 'Unable to save progress.');
                renderActiveLesson();
                return;
            }
            lesson.status = newStatus;
            updateModuleProgress();
            renderLessonsSidebar();
            renderActiveLesson();
        })
        .catch(() => {
            btn.disabled = false;
            renderActiveLesson();
            alert('Network error saving progress.');
        });
    }

    function copyWorkspaceCommand() {
        const text = document.getElementById('ws-lesson-commands').textContent;
        navigator.clipboard.writeText(text).then(() => {
            const btn = document.getElementById('ws-copy-btn');
            const orig = btn.textContent;
            btn.textContent = '✓ Copied!';
            setTimeout(() => { btn.textContent = orig; }, 1600);
        });
    }

    document.getElementById('ws-lesson-search').addEventListener('input', e => {
        searchFilter = e.target.value;
        renderLessonsSidebar();
    });

    // Actual study time heartbeat tracker (records visible workspace seconds cleanly)
    let studyTickStart = Date.now();
    function flushStudyTime(useBeacon) {
        const lesson = WS_LESSONS[activeIdx];
        if (!lesson) return;
        const now = Date.now();
        const elapsed = Math.floor((now - studyTickStart) / 1000);
        studyTickStart = now;
        if (elapsed < 5) return;

        const capped = Math.min(120, elapsed);
        const fd = new FormData();
        fd.append('_csrf', WS_CSRF_TOKEN);
        fd.append('course_code', WS_COURSE_CODE);
        fd.append('lesson_code', lesson.code);
        fd.append('seconds', String(capped));

        if (useBeacon && navigator.sendBeacon) {
            navigator.sendBeacon('/student/curriculum/track-time', fd);
            return;
        }
        fetch('/student/curriculum/track-time', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: fd,
            keepalive: true
        }).catch(() => {});
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            flushStudyTime(true);
        } else {
            studyTickStart = Date.now();
        }
    });
    window.addEventListener('pagehide', () => flushStudyTime(true));
    setInterval(() => {
        if (document.visibilityState === 'visible') {
            flushStudyTime(false);
        }
    }, 30000);

    document.addEventListener('DOMContentLoaded', () => {
        updateModuleProgress();
        renderLessonsSidebar();
        renderActiveLesson();
        studyTickStart = Date.now();
    });
    </script>
</body>
</html>
