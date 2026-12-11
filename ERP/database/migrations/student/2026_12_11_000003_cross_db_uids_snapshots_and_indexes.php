<?php
declare(strict_types=1);

use Database\MigrationHelper;

return static function (PDO $pdo): void {
    // 1. Cross-DB UIDs & Snapshot columns for Student-side tables
    MigrationHelper::addColumnIfMissing($pdo, 'student_enrollments', 'content_uid', 'CHAR(36) NULL AFTER `subject_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'student_enrollments', 'course_title_snapshot', 'VARCHAR(180) NULL AFTER `content_uid`');
    MigrationHelper::addColumnIfMissing($pdo, 'student_enrollments', 'last_accessed_at', 'DATETIME NULL AFTER `progress_pct`');

    MigrationHelper::addColumnIfMissing($pdo, 'student_lesson_progress', 'content_uid', 'CHAR(36) NULL AFTER `lesson_code`');

    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'content_uid', 'CHAR(36) NULL AFTER `assignment_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'course_code', 'VARCHAR(64) NULL AFTER `student_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'assignment_title_snapshot', 'VARCHAR(255) NULL AFTER `course_code`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'max_score_snapshot', 'INT NULL AFTER `assignment_title_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'due_date_snapshot', 'DATE NULL AFTER `max_score_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'file_mime', 'VARCHAR(120) NULL AFTER `file_name`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'file_size', 'INT UNSIGNED NULL AFTER `file_mime`');
    MigrationHelper::addColumnIfMissing($pdo, 'assessment_submissions', 'storage_path', 'VARCHAR(255) NULL AFTER `file_size`');

    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'content_uid', 'CHAR(36) NULL AFTER `exam_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'exam_code_snapshot', 'VARCHAR(40) NULL AFTER `student_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'exam_title_snapshot', 'VARCHAR(200) NULL AFTER `exam_code_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'course_code_snapshot', 'VARCHAR(64) NULL AFTER `exam_title_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'passing_marks_snapshot', 'DECIMAL(6,2) NULL AFTER `course_code_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'duration_minutes_snapshot', 'SMALLINT UNSIGNED NULL AFTER `passing_marks_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'online_exam_attempts', 'questions_snapshot_json', 'LONGTEXT NULL AFTER `duration_minutes_snapshot`');

    MigrationHelper::addColumnIfMissing($pdo, 'job_applications', 'content_uid', 'CHAR(36) NULL AFTER `job_opening_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'job_applications', 'opening_title_snapshot', 'VARCHAR(255) NULL AFTER `student_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'job_applications', 'company_name_snapshot', 'VARCHAR(255) NULL AFTER `opening_title_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'job_applications', 'employment_type_snapshot', 'VARCHAR(128) NULL AFTER `company_name_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'job_applications', 'location_snapshot', 'VARCHAR(255) NULL AFTER `employment_type_snapshot`');

    MigrationHelper::addColumnIfMissing($pdo, 'project_applications', 'content_uid', 'CHAR(36) NULL AFTER `project_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'project_applications', 'project_title_snapshot', 'VARCHAR(255) NULL AFTER `student_id`');
    MigrationHelper::addColumnIfMissing($pdo, 'project_applications', 'company_name_snapshot', 'VARCHAR(255) NULL AFTER `project_title_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'project_applications', 'project_type_snapshot', 'VARCHAR(128) NULL AFTER `company_name_snapshot`');
    MigrationHelper::addColumnIfMissing($pdo, 'project_applications', 'engagement_snapshot', 'VARCHAR(255) NULL AFTER `project_type_snapshot`');

    // 2. Performance Composite Indexes on Student DB
    MigrationHelper::addIndexIfMissing($pdo, 'student_enrollments', 'idx_se_student_status', '`student_id`, `status`');
    MigrationHelper::addIndexIfMissing($pdo, 'student_lesson_progress', 'idx_slp_student_subject', '`student_id`, `subject_code`');
    MigrationHelper::addIndexIfMissing($pdo, 'attendance', 'idx_attendance_student_subj_date', '`student_id`, `subject_id`, `date`');
    MigrationHelper::addIndexIfMissing($pdo, 'attendance', 'idx_attendance_student_date', '`student_id`, `date`');
    MigrationHelper::addIndexIfMissing($pdo, 'exams', 'idx_exams_class_date', '`class_id`, `exam_date`');
    MigrationHelper::addIndexIfMissing($pdo, 'marks', 'idx_marks_student_subject', '`student_id`, `subject_id`');
    MigrationHelper::addIndexIfMissing($pdo, 'assessment_submissions', 'idx_as_student_submitted', '`student_id`, `submitted_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'assessment_submissions', 'idx_as_content_uid', '`content_uid`');
    MigrationHelper::addIndexIfMissing($pdo, 'online_exam_attempts', 'idx_oea_student_exam_status', '`student_id`, `exam_id`, `status`');
    MigrationHelper::addIndexIfMissing($pdo, 'online_exam_attempts', 'idx_oea_content_uid', '`content_uid`');
    MigrationHelper::addIndexIfMissing($pdo, 'fees', 'idx_fees_student_status_due', '`student_id`, `status`, `due_date`');
    MigrationHelper::addIndexIfMissing($pdo, 'fee_payments', 'idx_fp_fee_status', '`fee_id`, `status`');
    MigrationHelper::addIndexIfMissing($pdo, 'fee_payments', 'idx_fp_paid_at', '`paid_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'announcements', 'idx_ann_audience_created', '`audience`, `created_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'certificates', 'idx_cert_student_status_issued', '`student_id`, `status`, `issued_on`');
    MigrationHelper::addIndexIfMissing($pdo, 'live_classes', 'idx_lc_status_sched', '`status`, `scheduled_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'job_applications', 'idx_ja_student_applied', '`student_id`, `applied_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'job_applications', 'idx_ja_content_uid', '`content_uid`');
    MigrationHelper::addIndexIfMissing($pdo, 'project_applications', 'idx_pa_student_applied', '`student_id`, `applied_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'project_applications', 'idx_pa_content_uid', '`content_uid`');
    MigrationHelper::addIndexIfMissing($pdo, 'audit_logs', 'idx_audit_action_created', '`action`, `created_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'audit_logs', 'idx_audit_created', '`created_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'password_resets', 'idx_pw_reset_user_exp', '`user_id`, `expires_at`');
    MigrationHelper::addIndexIfMissing($pdo, 'sessions', 'idx_sessions_user', '`user_id`');
};
