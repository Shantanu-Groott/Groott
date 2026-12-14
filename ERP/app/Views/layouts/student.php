<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title ?? 'Student Dashboard') ?> - Kalavanta Edutech</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;0,6..72,600;1,6..72,400&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-sage: #e8efe9;
            --bg-surface: #f4f7f4;
            --sidebar-bg: #ffffffff;
            --card-bg: #ffffff;
            --card-muted: #f7faf7;
            --text-dark: #1e2d24;
            --text-muted: #5e7164;
            --primary-green: #2d6a4f;
            --primary-hover: #1b4332;
            --accent-green: #40916c;
            --pill-active: #d8e5d8;
            --pill-green: #d1e7dd;
            --border-sage: #d5e0d5;
            --border-light: #e5ede5;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: var(--bg-sage);
            color: var(--text-dark);
            height: 100vh;
            min-height: 100vh;
            display: flex;
            overflow: hidden;
        }

        .font-serif {
            font-family: 'Newsreader', serif;
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }

        /* Outer Layout */
        .portal-layout {
            display: flex;
            width: 100%;
            height: 100vh;
            max-height: 100vh;
            overflow: hidden;
            gap: 0;
        }

        /* Sage Minimal Sidebar (Full Screen Height & Scroll-Locked) */
        .portal-sidebar {
            width: 250px;
            height: 100vh;
            max-height: 100vh;
            background: var(--sidebar-bg);
            margin: 0;
            padding: 24px 16px 18px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            flex-shrink: 0;
            border-right: 1px solid var(--border-sage);
            border-top: none;
            border-bottom: none;
            border-left: none;
            border-radius: 0;
            position: sticky;
            top: 0;
            left: 0;
            z-index: 50;
            overflow: hidden;
        }

        .sidebar-inner-top {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-height: 0;
            overflow: hidden;
        }

        .sidebar-nav-container {
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            overscroll-behavior: contain;
            padding-right: 4px;
            scrollbar-width: thin;
            scrollbar-color: #c4d4c4 transparent;
        }

        .sidebar-nav-container::-webkit-scrollbar {
            width: 4px;
        }

        .sidebar-nav-container::-webkit-scrollbar-thumb {
            background-color: #c4d4c4;
            border-radius: 4px;
        }

        .sidebar-nav-container::-webkit-scrollbar-track {
            background: transparent;
        }

        /* User Profile Pill at top of sidebar */
        .user-profile-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding: 4px;
        }

        .avatar-circle {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: #2d6a4f;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1rem;
            flex-shrink: 0;
            border: 2px solid #ffffff;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        }

        .user-meta-name {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--text-dark);
            line-height: 1.2;
        }

        .user-badges-row {
            display: flex;
            gap: 6px;
            margin-top: 4px;
        }

        .pill-tag {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 2px 7px;
            border-radius: 9999px;
            letter-spacing: 0.5px;
        }

        .pill-premium {
            background: #d8e5d8;
            color: #244833;
        }

        .pill-role {
            background: #cce3d4;
            color: #1b4332;
        }

        /* Green Primary Action Button (+ New Diagram) */
        .btn-sidebar-action {
            width: 100%;
            padding: 12px 16px;
            background: #347a57;
            color: #ffffff;
            border: none;
            border-radius: 14px;
            font-size: 0.88rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            box-shadow: 0 2px 6px rgba(52, 122, 87, 0.25);
            transition: all 0.2s ease;
            text-decoration: none;
            margin-bottom: 22px;
        }

        .btn-sidebar-action:hover {
            background: #285f43;
            transform: translateY(-1px);
        }

        /* Navigation List */
        .sidebar-nav-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .sidebar-nav-item a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 600;
            border-radius: 12px;
            transition: all 0.15s ease;
        }

        .sidebar-nav-item a:hover {
            color: var(--text-dark);
            background: rgba(216, 229, 216, 0.5);
        }

        .sidebar-nav-item.active a {
            color: #173827;
            background: var(--pill-active);
            font-weight: 700;
        }

        .sidebar-nav-item svg {
            width: 19px;
            height: 19px;
            stroke-width: 1.8;
            color: currentColor;
        }

        /* Bottom Settings link */
        .sidebar-bottom {
            padding-top: 16px;
            border-top: 1px solid var(--border-sage);
        }

        .sidebar-bottom a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.84rem;
            font-weight: 600;
            border-radius: 10px;
            transition: all 0.15s ease;
        }

        .sidebar-bottom a svg {
            width: 14px;
            height: 14px;
            stroke-width: 2;
            color: currentColor;
            flex-shrink: 0;
            opacity: 0.85;
            transition: transform 0.15s ease;
        }

        .sidebar-bottom a:hover {
            color: var(--text-dark);
            background: rgba(216, 229, 216, 0.5);
        }

        .sidebar-bottom a:hover svg {
            transform: translateX(2px);
            opacity: 1;
        }

        /* Main Workspace Canvas */
        .portal-canvas {
            flex: 1;
            height: 100vh;
            max-height: 100vh;
            background: var(--bg-sage);
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            overscroll-behavior: contain;
            scrollbar-width: thin;
            scrollbar-color: #cbd5cb transparent;
        }

        .portal-canvas::-webkit-scrollbar {
            width: 6px;
        }

        .portal-canvas::-webkit-scrollbar-thumb {
            background-color: #cbd5cb;
            border-radius: 4px;
        }

        .portal-canvas::-webkit-scrollbar-track {
            background: transparent;
        }

        /* Canvas Top Header Row */
        .canvas-topbar {
            padding: 24px 36px 12px 36px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .canvas-title-group h1 {
            font-size: 2.2rem;
            font-weight: 500;
            color: #183324;
            letter-spacing: -0.5px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .search-pill-container {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .search-pill-box {
            background: #ffffff;
            border: 1px solid var(--border-sage);
            border-radius: 14px;
            padding: 8px 14px;
            display: flex;
            align-items: center;
            gap: 9px;
            width: 300px;
            max-width: 100%;
            position: relative;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .search-pill-box:focus-within {
            border-color: var(--primary-green);
            box-shadow: 0 0 0 3px rgba(45, 106, 79, 0.12);
        }
        .global-search-dropdown {
            display: none;
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: min(460px, 92vw);
            max-height: 440px;
            overflow-y: auto;
            background: #ffffff;
            border: 1px solid #d5e2d7;
            border-radius: 16px;
            box-shadow: 0 18px 40px rgba(18, 42, 28, 0.16);
            z-index: 1200;
            padding: 8px;
        }
        .global-search-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 12px;
            border-radius: 11px;
            text-decoration: none;
            color: var(--text-dark);
            transition: background 0.12s ease;
        }
        .global-search-item:hover,
        .global-search-item.is-active {
            background: #eef6f0;
        }
        .global-search-badge {
            font-size: 0.68rem;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 999px;
            background: #e6f3ea;
            color: #1c4b32;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .search-pill-box input {
            border: none;
            outline: none;
            font-size: 0.85rem;
            color: var(--text-dark);
            width: 100%;
            background: transparent;
        }

        .search-pill-box input::placeholder {
            color: #8c9e91;
        }

        .icon-notification-btn {
            background: #ffffff;
            border: 1px solid var(--border-sage);
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            cursor: pointer;
            text-decoration: none;
            transition: all 0.15s ease;
        }

        .icon-notification-btn:hover {
            color: var(--text-dark);
            background: #eef3ee;
        }

        /* Content Body Wrapper */
        .canvas-content {
            padding: 16px 36px 36px 36px;
            flex: 1;
        }

        @media (max-width: 1024px) {
            .portal-layout {
                flex-direction: column;
                height: auto;
                max-height: none;
                overflow: visible;
                padding: 0;
            }
            .portal-sidebar {
                width: 100%;
                height: auto;
                max-height: none;
                border-radius: 0;
                border-right: none;
                border-bottom: 1px solid var(--border-sage);
                position: static;
                overflow: visible;
            }
            .sidebar-inner-top {
                overflow: visible;
            }
            .sidebar-nav-container {
                overflow: visible;
            }
            .portal-canvas {
                height: auto;
                max-height: none;
                overflow: visible;
            }
            .canvas-topbar {
                flex-direction: column;
                align-items: flex-start;
                padding: 20px;
            }
            .canvas-content {
                padding: 16px 20px 24px 20px;
            }
            .global-search-dropdown {
                left: 0;
                right: auto;
                width: min(420px, calc(100vw - 40px));
            }
        }
    </style>
</head>
<body>
    <div class="portal-layout">
        
        <!-- Left Sage Minimal Sidebar (Full Height & Scroll-Locked) -->
        <aside class="portal-sidebar">
            <div class="sidebar-inner-top">
                <!-- Brand Header Matching Mockup -->
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 22px; padding: 2px 2px;">
                    <a href="/student/dashboard" style="display: flex; align-items: center; gap: 9px; text-decoration: none;">
                        <img src="/assets/img/logo.png" alt="Kalavanta" style="height: 28px; width: auto; object-fit: contain;">
                    </a>
                </div>

                <!-- User Profile Pill (Clickable link to profile) -->
                <?php
                    $sidebarStudentName = trim((string)($student['name'] ?? $fullName ?? \App\Core\Session::get('user_name', '')));
                    $sidebarDisplayName = $sidebarStudentName !== '' ? $sidebarStudentName : 'Student';
                    $sidebarAvatarChar = $sidebarStudentName !== '' ? mb_strtoupper(mb_substr($sidebarStudentName, 0, 1)) : '?';
                ?>
                <a href="/student/profile" class="user-profile-header" style="text-decoration: none; display: flex; align-items: center; gap: 12px; margin-bottom: 20px; padding: 6px; border-radius: 12px; transition: background 0.15s ease;" title="View Student Profile">
                    <div class="avatar-circle">
                        <?= htmlspecialchars($sidebarAvatarChar) ?>
                    </div>
                    <div>
                        <div class="user-meta-name">
                            <?= htmlspecialchars($sidebarDisplayName) ?>
                        </div>
                        <div style="font-size: 0.72rem; color: #627467; font-weight: 600; margin-top: 1px;">
                            Student Profile &rarr;
                        </div>
                    </div>
                </a>

                <!-- Green New Diagram Button -->
                <a href="/student/curriculum" class="btn-sidebar-action">
                    <span style="font-size: 1.1rem; line-height: 1;">+</span>
                    <span>New Study Lab</span>
                </a>

                <!-- Scroll-Locked Navigation Container -->
                <div class="sidebar-nav-container">
                    <?php $currentUri = $_SERVER['REQUEST_URI'] ?? ''; ?>
                    <ul class="sidebar-nav-list">
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/dashboard') !== false ? 'active' : '' ?>">
                            <a href="/student/dashboard">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                                </svg>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/curriculum') !== false ? 'active' : '' ?>">
                            <a href="/student/curriculum">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                                </svg>
                                <span>Curriculum</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/attendance') !== false ? 'active' : '' ?>">
                            <a href="/student/attendance">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <span>Attendance Log</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/results') !== false ? 'active' : '' ?>">
                            <a href="/student/results">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span>Exam Grades</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/assignments') !== false ? 'active' : '' ?>">
                            <a href="/student/assignments">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                </svg>
                                <span>Assignments</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/online-exams') !== false ? 'active' : '' ?>">
                            <a href="/student/online-exams">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                <span>Online Exam</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/fees') !== false ? 'active' : '' ?>">
                            <a href="/student/fees">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <rect x="2" y="5" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" />
                                    <line x1="2" y1="10" x2="22" y2="10" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <span>Fees</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/notices') !== false ? 'active' : '' ?>">
                            <a href="/student/notices">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <span>Notices</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/certificate') !== false ? 'active' : '' ?>">
                            <a href="/student/certificate">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.62 48.62 0 0 1 12 20.904a48.62 48.62 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 7.74-3.342M6.75 15a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Zm0 0v-3.675A55.378 55.378 0 0 1 12 8.443m-7.007 11.55A5.981 5.981 0 0 0 6.75 15.75v-1.5" />

                                </svg>
                                <span>Certificate</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/openings') !== false ? 'active' : '' ?>">
                            <a href="/student/openings">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                                <span>Openings</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/projects') !== false ? 'active' : '' ?>">
                            <a href="/student/projects">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                </svg>
                                <span>Projects</span>
                            </a>
                        </li>
                        <li class="sidebar-nav-item <?= strpos($currentUri, '/student/live-class') !== false ? 'active' : '' ?>">
                            <a href="/student/live-class" style="color: #b91c1c;">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                </svg>
                                <span>Live Lab 🔴</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Bottom Settings / Logout -->
            <div class="sidebar-bottom" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-top: 14px; border-top: 1px solid #dbe5db;">
                <a href="/student/profile" style="display: inline-flex; align-items: center; gap: 8px; color: #3b5343; text-decoration: none; font-size: 0.84rem; font-weight: 600;">
                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span>Settings</span>
                </a>

                <form action="/logout" method="POST" style="margin: 0; padding: 0; display: inline;">
                    <?= \App\Core\Csrf::field() ?>
                    <button type="submit" title="Sign out" style="display: inline-flex; align-items: center; gap: 5px; color: #843030; text-decoration: none; font-size: 0.76rem; font-weight: 600; padding: 4px 8px; border-radius: 6px; background: rgba(132, 48, 48, 0.08); border: none; cursor: pointer; font-family: inherit;">
                        <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                        <span>Exit</span>
                    </button>
                </form>
            </div>
        </aside>

        <!-- Main Workspace Canvas -->
        <main class="portal-canvas">
            
            <!-- Topbar with Serife Title & Search Pill -->
            <header class="canvas-topbar">
                <div class="canvas-title-group">
                    <?php if (!empty($headerTitle)): ?>
                        <div style="display: flex; align-items: flex-start; gap: 12px;">
                            <?php if (!empty($backUrl)): ?>
                                <a href="<?= htmlspecialchars($backUrl) ?>" style="color: #183324; text-decoration: none; font-size: 1.25rem; font-weight: 700; line-height: 1.2; margin-top: 2px;" title="Back">&larr;</a>
                            <?php endif; ?>
                            <?php if (!empty($headerIcon)): ?>
                                <div style="margin-top: 3px; flex-shrink: 0; display: flex; align-items: center;">
                                    <?= $headerIcon ?>
                                </div>
                            <?php endif; ?>
                            <div>
                                <h1 class="font-serif" style="margin: 0; line-height: 1.2;">
                                    <?= htmlspecialchars($headerTitle) ?>
                                </h1>
                                <?php if (!empty($headerSubtitle)): ?>
                                    <p style="font-size: 0.8rem; color: #627467; margin: 3px 0 0 0; font-weight: 500;">
                                        <?= htmlspecialchars($headerSubtitle) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <h1 class="font-serif">
                            Welcome back, <?= htmlspecialchars(explode(' ', (string)\App\Core\Session::get('user_name', 'Student'))[0]) ?>!
                            <img src="/assets/img/wave-hand.png" alt="Wave" style="height: 82px; width: auto; object-fit: contain; vertical-align: middle; margin-left: 8px; display: inline-block;">
                        </h1>
                    <?php endif; ?>
                </div>

                <div class="search-pill-container">
                    <div class="search-pill-box" id="globalSearchBox">
                        <svg width="16" height="16" fill="none" stroke="#718576" viewBox="0 0 24 24" style="flex-shrink: 0;">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input type="text"
                               id="globalPortalSearch"
                               autocomplete="off"
                               aria-label="Search portal features, courses, exams, and records"
                               aria-expanded="false"
                               aria-controls="globalSearchResults"
                               placeholder="<?= !empty($searchPlaceholder) ? htmlspecialchars($searchPlaceholder) : 'Search features, courses, exams...' ?>">
                        <button type="button"
                                id="globalSearchClear"
                                aria-label="Clear search"
                                style="display: none; background: transparent; border: none; color: #718576; cursor: pointer; font-size: 1rem; line-height: 1; padding: 0 2px;">&times;</button>
                        <kbd style="font-size: 0.65rem; font-weight: 700; color: #7a8d80; background: #f2f5f3; border: 1px solid #dbe5db; border-radius: 5px; padding: 1px 5px; flex-shrink: 0; font-family: inherit;">/</kbd>
                        <div id="globalSearchResults" class="global-search-dropdown" role="listbox"></div>
                    </div>
                    
                    <a href="/student/notices" class="icon-notification-btn" title="Notices">
                        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                    </a>
                </div>
            </header>

            <!-- Portal Banner / Maintenance State from content.portal_settings -->
            <?php
                $ps = $portalSettings ?? [];
                $pStatus = (string)($ps['portal_status'] ?? 'operational');
                $pBanner = trim((string)($ps['banner_notice'] ?? ''));
                $pSupport = trim((string)($ps['support_email'] ?? ''));
            ?>
            <?php if ($pBanner !== ''): ?>
                <div style="margin: 0 0 16px 0; padding: 12px 18px; border-radius: 14px; background: #fefce8; border: 1px solid #fde68a; color: #854d0e; font-size: 0.84rem; font-weight: 600; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <span><?= htmlspecialchars($pBanner) ?></span>
                    <?php if ($pSupport !== ''): ?>
                        <span style="font-size: 0.78rem; color: #713f12;">Support: <a href="mailto:<?= htmlspecialchars($pSupport) ?>" style="color: inherit; font-weight: 700;"><?= htmlspecialchars($pSupport) ?></a></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($dbUnavailableMsg)): ?>
                <div role="alert" style="margin: 0 0 16px 0; padding: 12px 18px; border-radius: 14px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 0.84rem; font-weight: 600; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <span><?= htmlspecialchars((string)$dbUnavailableMsg) ?></span>
                    <span style="font-size: 0.78rem; color: #b91c1c; font-weight: 700;">Service Unavailable (503)</span>
                </div>
            <?php endif; ?>

            <?php if ((isset($contentAvailable) && $contentAvailable === false) || !empty($contentError) || !\App\Models\ContentCatalog::isAvailable() || !\App\Models\OnlineExam::isContentAvailable()): ?>
                <div role="status" style="margin: 0 0 16px 0; padding: 11px 18px; border-radius: 14px; background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; font-size: 0.84rem; font-weight: 600; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <span>Content catalog is temporarily offline &mdash; displaying cached catalog data and your saved student records.</span>
                    <span style="font-size: 0.78rem; color: #c2410c;">Degraded Read Mode</span>
                </div>
            <?php endif; ?>

            <!-- Page Body -->
            <div class="canvas-content">
                <?php if ($pStatus === 'maintenance'): ?>
                    <div style="background: #ffffff; border: 1px solid #fde68a; border-radius: 22px; padding: 48px 28px; text-align: center; max-width: 640px; margin: 40px auto;">
                        <h2 style="margin: 0 0 10px 0; color: #92400e;">Scheduled Portal Maintenance</h2>
                        <p style="color: #627467; font-size: 0.92rem; line-height: 1.6; margin: 0 0 14px 0;">
                            The Student Portal is currently undergoing scheduled maintenance. Please check back shortly.
                        </p>
                        <?php if ($pSupport !== ''): ?>
                            <p style="font-size: 0.84rem; color: #1c4b32; font-weight: 700; margin: 0;">Need urgent assistance? Contact <?= htmlspecialchars($pSupport) ?></p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?= $content ?>
                    <?php if (isset($pagination) && is_array($pagination) && ($pagination['total_pages'] ?? 1) > 1): ?>
                        <?php
                            $pgPage  = (int)$pagination['page'];
                            $pgTotal = (int)$pagination['total_pages'];
                            $pgStart = max(1, $pgPage - 2);
                            $pgEnd   = min($pgTotal, $pgPage + 2);
                        ?>
                        <nav aria-label="Pagination" style="margin: 22px 0 6px 0; padding: 12px 18px; background: #ffffff; border: 1px solid #e6ece6; border-radius: 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <span style="font-size: 0.82rem; color: #627467; font-weight: 600;">
                                Showing <?= (int)$pagination['from'] ?>&ndash;<?= (int)$pagination['to'] ?> of <?= (int)$pagination['total'] ?>
                            </span>
                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <?php if (!empty($pagination['has_prev'])): ?>
                                    <a href="<?= htmlspecialchars(\App\Core\Paginator::pageUrl($pgPage - 1)) ?>" style="padding: 6px 12px; border-radius: 9999px; border: 1px solid #dbe5db; background: #ffffff; color: #183324; font-size: 0.8rem; font-weight: 600; text-decoration: none;">&larr; Prev</a>
                                <?php endif; ?>
                                <?php for ($p = $pgStart; $p <= $pgEnd; $p++): ?>
                                    <a href="<?= htmlspecialchars(\App\Core\Paginator::pageUrl($p)) ?>" style="padding: 6px 11px; border-radius: 9999px; border: 1px solid <?= $p === $pgPage ? '#2d6a4f' : '#dbe5db' ?>; background: <?= $p === $pgPage ? '#2d6a4f' : '#ffffff' ?>; color: <?= $p === $pgPage ? '#ffffff' : '#183324' ?>; font-size: 0.8rem; font-weight: 700; text-decoration: none;"><?= $p ?></a>
                                <?php endfor; ?>
                                <?php if (!empty($pagination['has_next'])): ?>
                                    <a href="<?= htmlspecialchars(\App\Core\Paginator::pageUrl($pgPage + 1)) ?>" style="padding: 6px 12px; border-radius: 9999px; border: 1px solid #dbe5db; background: #ffffff; color: #183324; font-size: 0.8rem; font-weight: 600; text-decoration: none;">Next &rarr;</a>
                                <?php endif; ?>
                            </div>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>

    </div>

    <script src="/assets/js/app.js"></script>
</body>
</html>
