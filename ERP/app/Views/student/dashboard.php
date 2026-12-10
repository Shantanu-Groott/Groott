<div style="display: flex; flex-direction: column; gap: 32px;">

    <!-- Top Row: Quick Stats & Student Hub Banner -->
    <div style="display: flex; justify-content: space-between; align-items: stretch; gap: 24px; flex-wrap: wrap;">

        <!-- Left: Quick Stats Cards (100% DB-driven) -->
        <div style="flex: 1; min-width: 320px;">
            <h3 style="font-size: 1.15rem; font-weight: 700; color: #1e2d24; margin-bottom: 14px;">Quick Stats</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 14px;">

                <div style="background: #ffffff; border: 1px solid #d8e2d8; border-radius: 16px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <div style="font-size: 0.8rem; font-weight: 600; color: #627467; margin-bottom: 6px;">Enrolled Courses</div>
                    <div style="font-size: 1.85rem; font-weight: 700; color: #183324; line-height: 1;">
                        <?= count($enrolledCourses ?? []) ?>
                    </div>
                </div>

                <div style="background: #ffffff; border: 1px solid #d8e2d8; border-radius: 16px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <div style="font-size: 0.8rem; font-weight: 600; color: #627467; margin-bottom: 6px;">Attendance Rate</div>
                    <div style="font-size: 1.65rem; font-weight: 700; color: #183324; line-height: 1.2;">
                        <?= number_format((float)($attendanceStats['percentage'] ?? 0), 1) ?>%
                    </div>
                </div>

                <div style="background: #ffffff; border: 1px solid #d8e2d8; border-radius: 16px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                    <div style="font-size: 0.8rem; font-weight: 600; color: #627467; margin-bottom: 6px;">Completed Lessons</div>
                    <div style="font-size: 1.85rem; font-weight: 700; color: #183324; line-height: 1;">
                        <?= (int)($completedLessonsTotal ?? 0) ?>
                    </div>
                </div>

            </div>
        </div>

        <!-- Right: Student Hub Card (DB Live/Scheduled Class) -->
        <div style="width: 100%; max-width: 380px; min-height: 170px; background: #cbe0d2 url('/assets/img/student-hub-bg.png') no-repeat right center / cover; border-radius: 20px; padding: 22px 24px; display: flex; flex-direction: column; justify-content: space-between; position: relative; border: 1px solid #b5d5bf; box-shadow: 0 2px 8px rgba(33, 75, 52, 0.06);">
            <div>
                <h4 style="font-size: 1.15rem; font-weight: 800; color: #153e28; margin-bottom: 4px;">Student Hub</h4>
                <?php if (!empty($activeLiveClass)): ?>
                    <p style="font-size: 0.82rem; color: #234f36; line-height: 1.4; max-width: 220px; font-weight: 700;">
                        LIVE NOW: <?= htmlspecialchars($activeLiveClass['title']) ?>
                    </p>
                <?php elseif (!empty($nextLiveClass)): ?>
                    <p style="font-size: 0.8rem; color: #234f36; line-height: 1.4; max-width: 220px; font-weight: 600;">
                        Next: <?= htmlspecialchars($nextLiveClass['title']) ?> (<?= date('M d, h:i A', strtotime((string)$nextLiveClass['scheduled_at'])) ?>)
                    </p>
                <?php else: ?>
                    <p style="font-size: 0.82rem; color: #234f36; line-height: 1.45; max-width: 220px; font-weight: 500;">
                        Check your upcoming live classes, room codes, and recorded lab sessions.
                    </p>
                <?php endif; ?>
            </div>
            <div style="margin-top: 14px;">
                <a href="/student/live-class" style="display: inline-block; background: #1c4b32; color: #ffffff; padding: 9px 20px; border-radius: 12px; font-size: 0.82rem; font-weight: 700; text-decoration: none; box-shadow: 0 2px 6px rgba(28, 75, 50, 0.3); transition: background 0.15s;">
                    <?= !empty($activeLiveClass) ? 'Join Live Class &rarr;' : 'Live Class Hub &rarr;' ?>
                </a>
            </div>
        </div>

    </div>

    <!-- Section 2: Enrolled Courses (100% DB-driven) -->
    <div>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.15rem; font-weight: 700; color: #1e2d24; margin: 0;">My Courses</h3>
            <a href="/student/curriculum" style="font-size: 0.82rem; font-weight: 600; color: #2d6a4f; text-decoration: none;">View All Courses &rarr;</a>
        </div>

        <?php if (empty($enrolledCourses)): ?>
            <div style="background: #ffffff; border: 1px dashed #c8d9cc; border-radius: 18px; padding: 36px 24px; text-align: center;">
                <p style="font-size: 0.98rem; font-weight: 700; color: #183324; margin: 0 0 6px 0;">You are not enrolled in any courses yet</p>
                <p style="font-size: 0.82rem; color: #627467; margin: 0 0 16px 0;">Browse available curriculum tracks and enroll to start learning.</p>
                <a href="/student/curriculum" style="display: inline-block; background: #1c4b32; color: #ffffff; padding: 9px 22px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; text-decoration: none;">Explore Curriculum &rarr;</a>
            </div>
        <?php else: ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px;">
                <?php foreach (array_slice($enrolledCourses, 0, 4) as $course): ?>
                    <?php
                        $pct = (int)$course['progress_pct'];
                        $done = (int)$course['done_lessons'];
                        $tot = (int)$course['total_lessons'];
                        $updatedStr = !empty($course['updated_at']) ? date('M d, Y', strtotime((string)$course['updated_at'])) : 'Enrolled';
                    ?>
                    <div style="background: #ffffff; border: 1px solid #d8e2d8; border-radius: 18px; padding: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); transition: all 0.15s ease; cursor: pointer;"
                         onmouseover="this.style.transform='translateY(-2px)'; this.style.borderColor='#b2cbb7';"
                         onmouseout="this.style.transform='none'; this.style.borderColor='#d8e2d8';"
                         onclick="window.location='/student/curriculum?course=<?= rawurlencode($course['code']) ?>'">
                        <div style="background: #e2f0e5; border: 1px solid #cfe2d3; border-radius: 14px; height: 150px; display: flex; align-items: center; justify-content: center; overflow: hidden; padding: 4px;">
                            <img src="<?= htmlspecialchars($course['image']) ?>" alt="<?= htmlspecialchars($course['name']) ?>" style="width: 100%; height: 100%; object-fit: cover; object-position: center; display: block; border-radius: 10px;">
                        </div>
                        <div style="margin-top: 12px;">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                                <h4 style="font-size: 0.92rem; font-weight: 700; color: #183324; margin: 0 0 4px 0; line-height: 1.3;"><?= htmlspecialchars($course['name']) ?></h4>
                                <span style="font-size: 0.68rem; font-weight: 800; color: #1c4b32; background: #eaf5ee; padding: 2px 6px; border-radius: 6px;"><?= htmlspecialchars($course['code']) ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.74rem; color: #627467; margin-top: 8px; margin-bottom: 6px;">
                                <span>Progress</span>
                                <span style="font-weight: 700; color: #1c4b32;">
                                    <?= $tot > 0 ? "{$done} / {$tot} Lessons ({$pct}%)" : "{$pct}%" ?>
                                </span>
                            </div>
                            <div style="background: #e5ece6; height: 5px; border-radius: 3px; overflow: hidden;">
                                <div style="background: #2d6a4f; height: 100%; width: <?= $pct ?>%; border-radius: 3px;"></div>
                            </div>
                            <div style="margin-top: 8px; font-size: 0.72rem; color: #7a8d80;">Updated <?= htmlspecialchars($updatedStr) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Bottom Row: Campus Bulletins vs Recent Activity -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px; align-items: stretch;">

        <!-- Left Column: Campus Bulletins -->
        <div style="background: #ffffff; border: 1px solid #d8e2d8; border-radius: 18px; padding: 22px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid #edf2ed;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #eaf3ec; color: #1c4b32; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                        </div>
                        <div>
                            <h3 style="font-size: 1.08rem; font-weight: 700; color: #183324; margin: 0; line-height: 1.2;">Campus Bulletins</h3>
                            <span style="font-size: 0.72rem; color: #7a8d80;">Official institutional announcements</span>
                        </div>
                    </div>

                    <a href="/student/notices" style="font-size: 0.78rem; font-weight: 600; color: #2d6a4f; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 8px; background: #f0f6f1;">
                        <span>All Bulletins</span>
                        <span>&rarr;</span>
                    </a>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php if (!empty($notices)): ?>
                        <?php foreach ($notices as $notice): ?>
                            <?php
                                $catLabel = (string)($notice['category_override'] ?? 'Notice');
                                $isUrgent = !empty($notice['is_urgent_override']);
                                $badgeBg = $isUrgent ? '#fee2e2' : '#f0fdf4';
                                $badgeColor = $isUrgent ? '#991b1b' : '#166534';
                            ?>
                            <div style="padding: 12px 14px; border: 1px solid #eef3ee; border-radius: 12px; background: #fafcfa; transition: all 0.15s ease; cursor: pointer;" onclick="window.location='/student/notices'">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; gap: 8px;">
                                    <span style="font-size: 0.67rem; font-weight: 700; padding: 2px 7px; border-radius: 5px; background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; text-transform: uppercase; letter-spacing: 0.3px;">
                                        <?= htmlspecialchars($catLabel) ?>
                                    </span>
                                    <span style="font-size: 0.7rem; color: #8a9c8f; font-weight: 500;">
                                        <?= date('M d, Y', strtotime((string)$notice['created_at'])) ?>
                                    </span>
                                </div>
                                <h4 style="font-size: 0.86rem; font-weight: 600; color: #183324; margin: 0 0 4px 0; line-height: 1.35;">
                                    <?= htmlspecialchars((string)$notice['title']) ?>
                                </h4>
                                <p style="font-size: 0.74rem; color: #5b6f60; margin: 0; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                    <?= htmlspecialchars((string)$notice['body']) ?>
                                </p>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="padding: 28px 16px; text-align: center; color: #7a8d80; font-size: 0.82rem;">
                            No pending campus notices.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #edf2ed; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.72rem; color: #7a8d80;">Synced with Staff Announcements</span>
                <a href="/student/notices" style="font-size: 0.78rem; font-weight: 700; color: #2d6a4f; text-decoration: none;">Open Bulletins Desk &rarr;</a>
            </div>
        </div>

        <!-- Right Column: Recent Activity (100% DB-driven) -->
        <div style="background: #ffffff; border: 1px solid #d8e2d8; border-radius: 18px; padding: 22px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid #edf2ed;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #eaf3ec; color: #1c4b32; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <h3 style="font-size: 1.08rem; font-weight: 700; color: #183324; margin: 0; line-height: 1.2;">Recent Activity</h3>
                            <span style="font-size: 0.72rem; color: #7a8d80;">Live learning &amp; academic log</span>
                        </div>
                    </div>

                    <span style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.72rem; font-weight: 600; color: #2e7d32; background: #edf7ee; padding: 3px 9px; border-radius: 999px;">
                        <span style="width: 6px; height: 6px; border-radius: 50%; background: #2ecc71;"></span>
                        <span>Live Feed</span>
                    </span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php if (empty($recentActivity)): ?>
                        <div style="padding: 28px 16px; text-align: center; color: #7a8d80; font-size: 0.82rem;">
                            No recent academic activity recorded yet. Start a module or submit an assignment!
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentActivity as $act): ?>
                            <?php [$bg, $fg] = explode('|', $act['badge']); ?>
                            <div style="display: flex; align-items: flex-start; gap: 12px; padding: 12px 14px; border: 1px solid #eef3ee; border-radius: 12px; background: #fafcfa;">
                                <div style="flex: 1;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 3px;">
                                        <span style="font-size: 0.68rem; font-weight: 700; color: <?= htmlspecialchars($fg) ?>; background: <?= htmlspecialchars($bg) ?>; padding: 2px 7px; border-radius: 5px; text-transform: uppercase;">
                                            <?= htmlspecialchars($act['type']) ?>
                                        </span>
                                        <span style="font-size: 0.7rem; color: #8a9c8f;"><?= date('M d, Y', (int)$act['ts']) ?></span>
                                    </div>
                                    <p style="font-size: 0.84rem; font-weight: 600; color: #183324; margin: 4px 0 2px 0; line-height: 1.35;">
                                        <?= htmlspecialchars($act['title']) ?>
                                    </p>
                                    <div style="font-size: 0.74rem; color: #5b6f60;"><?= htmlspecialchars($act['meta']) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #edf2ed; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.72rem; color: #7a8d80;">Synced with student database</span>
                <a href="/student/profile" style="font-size: 0.78rem; font-weight: 700; color: #2d6a4f; text-decoration: none;">Full Activity Profile &rarr;</a>
            </div>
        </div>

    </div>

</div>
