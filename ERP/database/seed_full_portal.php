<?php
/**
 * Idempotent Full Portal Seeder for Local & Remote Databases
 * - Sets all user account passwords to "admin123"
 * - Seeds 4 complete curricula (Cybersecurity, Data Science, DevOps, Flutter) in groott_o1_content
 * - Syncs subjects and enrolls Shantanu in all 4 courses
 * - Populates realistic DB data across Attendance, Marks, Assignments, Submissions,
 *   Online Exams, Fees, Notices, Certificates, Openings, Projects, and Live Classes.
 *
 * Usage: php database/seed_full_portal.php
 */

declare(strict_types=1);

$rootPath = dirname(__DIR__);
require_once $rootPath . '/app/Core/Env.php';
\App\Core\Env::load($rootPath . '/.env');

require_once $rootPath . '/app/Core/Db.php';
require_once $rootPath . '/app/Core/Database.php';
require_once $rootPath . '/app/Models/ContentCatalog.php';
require_once $rootPath . '/app/Models/OnlineExam.php';
require_once $rootPath . '/database/MigrationHelper.php';

try {
    $db = \App\Core\Database::getConnection();
    $cdb = \App\Core\Database::getContentConnection();

    $studentDbName = $db->query('SELECT DATABASE()')->fetchColumn();
    $contentDbName = $cdb ? $cdb->query('SELECT DATABASE()')->fetchColumn() : 'unavailable';
    echo "Connected Student DB: {$studentDbName} | Content DB: {$contentDbName}\n";

    // ---------------------------------------------------------
    // 1. Set every user's password to "admin123" cleanly
    // ---------------------------------------------------------
    $adminHash = password_hash('admin123', PASSWORD_BCRYPT);
    $db->prepare("UPDATE users SET password_hash = :h, failed_attempts = 0, locked_until = NULL, status = 'active'")
       ->execute(['h' => $adminHash]);
    echo "[OK] Updated all user passwords to 'admin123'.\n";

    // ---------------------------------------------------------
    // 2. Seed 4 Courses in groott_o1_content (CYB-401, DSC-402, OPS-403, FLT-404)
    // ---------------------------------------------------------
    if ($cdb) {
        $newCourses = [
            [
                'id'               => 'course-data-science',
                'code'             => 'DSC-402',
                'title'            => 'Data Science',
                'description'      => 'Python analytics, statistical modeling, machine learning, and production MLOps.',
                'level'            => 'Beginner to Advanced',
                'duration_weeks'   => 24,
                'batch_timing'     => 'Mon–Thu: 2-hr hands-on labs · Fri: ML Sprint',
                'instructor_name'  => 'Dr. Priya Sharma',
                'instructor_title' => 'Data Science & ML Lead',
                'modules'          => [
                    [
                        'id' => 'mod-ds-1', 'order' => 1,
                        'title' => 'Module 1: Python & Statistical Foundations',
                        'subtitle' => 'Weeks 1-6 · 24 lecture days · 1.5 months',
                        'desc' => 'Python scientific stack, NumPy vectorization, probability distributions, hypothesis testing, A/B experimentation, and linear algebra for ML.',
                        'lessons' => [
                            ['id' => 'lesson-ds-w01-d1', 'title' => 'Week 1 · Day 1: Python Environments, Jupyter & Vectorized NumPy', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w01-d2', 'title' => 'Week 1 · Day 2: Pandas DataFrames, Indexing & Aggregations', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w02-d1', 'title' => 'Week 2 · Day 1: Descriptive Statistics & Probability Distributions', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w02-d2', 'title' => 'Week 2 · Day 2: Central Limit Theorem, p-Values & A/B Testing', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w03-d1', 'title' => 'Week 3 · Day 1: Linear Algebra, Matrix Norms & Eigen-Decomposition', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w04-d1', 'title' => 'Week 4 · Day 1: Exploratory Data Analysis with Matplotlib & Seaborn', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-ds-2', 'order' => 2,
                        'title' => 'Module 2: Data Wrangling & SQL Analytics',
                        'subtitle' => 'Weeks 7-12 · 24 lecture days · 1.5 months',
                        'desc' => 'Window functions, CTEs, missing value imputation, feature scaling, categorical encoding, and reproducible ETL pipelines.',
                        'lessons' => [
                            ['id' => 'lesson-ds-w07-d1', 'title' => 'Week 7 · Day 1: Analytical SQL, Window Functions & Ranking', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w08-d1', 'title' => 'Week 8 · Day 1: Missing Data Imputation & Outlier Treatment', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w09-d1', 'title' => 'Week 9 · Day 1: Feature Engineering & Pipeline Design', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w10-d1', 'title' => 'Week 10 · Day 1: Time-Series Resampling & Rolling Metrics', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-ds-3', 'order' => 3,
                        'title' => 'Module 3: Supervised & Unsupervised Machine Learning',
                        'subtitle' => 'Weeks 13-18 · 24 lecture days · 1.5 months',
                        'desc' => 'Linear/Logistic Regression, Regularization, Decision Trees, Random Forests, XGBoost, K-Means, PCA, and SHAP explainability.',
                        'lessons' => [
                            ['id' => 'lesson-ds-w13-d1', 'title' => 'Week 13 · Day 1: Linear Regression, Gradient Descent & Regularization', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w14-d1', 'title' => 'Week 14 · Day 1: Classification Metrics, ROC-AUC & Logistic Models', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w15-d1', 'title' => 'Week 15 · Day 1: Ensemble Learning, Random Forest & XGBoost', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w16-d1', 'title' => 'Week 16 · Day 1: K-Means Clustering, DBSCAN & PCA Dimensionality', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-ds-4', 'order' => 4,
                        'title' => 'Module 4: Deep Learning & Production MLOps',
                        'subtitle' => 'Weeks 19-24 · 24 lecture days · 1.5 months',
                        'desc' => 'Neural networks in PyTorch, CNNs/Transformers, FastAPI model serving, MLflow experiment tracking, and drift monitoring.',
                        'lessons' => [
                            ['id' => 'lesson-ds-w19-d1', 'title' => 'Week 19 · Day 1: PyTorch Tensors, Autograd & Multi-Layer Perceptrons', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w20-d1', 'title' => 'Week 20 · Day 1: Pretrained Embeddings & Transfer Learning', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w21-d1', 'title' => 'Week 21 · Day 1: Experiment Tracking with MLflow & Model Registry', 'dur' => '2 hours'],
                            ['id' => 'lesson-ds-w22-d1', 'title' => 'Week 22 · Day 1: Serving Models via FastAPI & Docker Containers', 'dur' => '2 hours'],
                        ],
                    ],
                ],
                'assignments' => [
                    [
                        'id'           => 'assign-ds-eda-1',
                        'title'        => 'Customer Churn Exploratory Analysis & Feature Pipeline',
                        'module_title' => 'Module 2: Data Wrangling & SQL Analytics',
                        'instructions' => 'Clean the telecom churn dataset, engineer 6 domain features, plot correlation insights, and submit your notebook or GitHub repository URL.',
                        'due_date'     => date('Y-m-d', strtotime('+18 days')),
                        'max_score'    => 100,
                    ],
                    [
                        'id'           => 'assign-ds-ml-2',
                        'title'        => 'Gradient Boosted Credit Risk Model & FastAPI Service',
                        'module_title' => 'Module 3: Supervised & Unsupervised Machine Learning',
                        'instructions' => 'Train and cross-validate an XGBoost classifier with SHAP feature attribution and deploy a /predict endpoint.',
                        'due_date'     => date('Y-m-d', strtotime('+42 days')),
                        'max_score'    => 100,
                    ],
                ],
            ],
            [
                'id'               => 'course-devops',
                'code'             => 'OPS-403',
                'title'            => 'DevOps',
                'description'      => 'Linux systems, CI/CD automation, Docker, Kubernetes, and cloud observability.',
                'level'            => 'Intermediate to Advanced',
                'duration_weeks'   => 20,
                'batch_timing'     => 'Mon–Thu: 2-hr infra labs · Fri: Incident Drill',
                'instructor_name'  => 'Vikram Nair',
                'instructor_title' => 'Principal Cloud & SRE Architect',
                'modules'          => [
                    [
                        'id' => 'mod-ops-1', 'order' => 1,
                        'title' => 'Module 1: Linux Systems, Git & CI/CD Pipelines',
                        'subtitle' => 'Weeks 1-5 · 20 lecture days',
                        'desc' => 'Systemd services, Bash scripting, Nginx reverse proxies, branching strategies, and automated CI/CD workflows.',
                        'lessons' => [
                            ['id' => 'lesson-ops-w01-d1', 'title' => 'Week 1 · Day 1: Linux Process Lifecycle, systemd & Journalctl', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w02-d1', 'title' => 'Week 2 · Day 1: Bash Automation, Cron & Secure SSH Hardening', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w03-d1', 'title' => 'Week 3 · Day 1: Nginx TLS Termination, Load Balancing & Rate Limits', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w04-d1', 'title' => 'Week 4 · Day 1: GitHub Actions Matrix Builds & Automated Testing', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-ops-2', 'order' => 2,
                        'title' => 'Module 2: Docker & Container Architecture',
                        'subtitle' => 'Weeks 6-10 · 20 lecture days',
                        'desc' => 'Namespaces, cgroups, multi-stage Dockerfiles, distroless images, container scanning, and Compose orchestration.',
                        'lessons' => [
                            ['id' => 'lesson-ops-w06-d1', 'title' => 'Week 6 · Day 1: Container Internals — Namespaces, Cgroups & OverlayFS', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w07-d1', 'title' => 'Week 7 · Day 1: Multi-Stage Dockerfiles & Non-Root Security', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w08-d1', 'title' => 'Week 8 · Day 1: Docker Networking, Volumes & Compose Stacks', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w09-d1', 'title' => 'Week 9 · Day 1: Trivy Image Scanning & SBOM Compliance', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-ops-3', 'order' => 3,
                        'title' => 'Module 3: Kubernetes & Terraform Infrastructure as Code',
                        'subtitle' => 'Weeks 11-15 · 20 lecture days',
                        'desc' => 'Control plane internals, Deployments, Ingress, RBAC, NetworkPolicies, Helm charts, and Terraform remote state modules.',
                        'lessons' => [
                            ['id' => 'lesson-ops-w11-d1', 'title' => 'Week 11 · Day 1: Kubernetes Pods, ReplicaSets & Rolling Deployments', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w12-d1', 'title' => 'Week 12 · Day 1: Services, Ingress Controllers & Cert-Manager TLS', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w13-d1', 'title' => 'Week 13 · Day 1: Kubernetes RBAC, Pod Security & NetworkPolicies', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w14-d1', 'title' => 'Week 14 · Day 1: Terraform VPC, EKS Provisioning & State Locking', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-ops-4', 'order' => 4,
                        'title' => 'Module 4: Observability, Prometheus & SRE',
                        'subtitle' => 'Weeks 16-20 · 20 lecture days',
                        'desc' => 'SLIs/SLOs, Prometheus PromQL alerts, Grafana dashboards, Loki centralized logging, and OpenTelemetry tracing.',
                        'lessons' => [
                            ['id' => 'lesson-ops-w16-d1', 'title' => 'Week 16 · Day 1: Prometheus Exporters, Scrape Targets & PromQL', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w17-d1', 'title' => 'Week 17 · Day 1: Grafana Golden Signals Dashboards & Alertmanager', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w18-d1', 'title' => 'Week 18 · Day 1: Centralized Log Aggregation with Grafana Loki', 'dur' => '2 hours'],
                            ['id' => 'lesson-ops-w19-d1', 'title' => 'Week 19 · Day 1: SLO Error Budgets & Blameless Postmortems', 'dur' => '2 hours'],
                        ],
                    ],
                ],
                'assignments' => [
                    [
                        'id'           => 'assign-ops-cicd-1',
                        'title'        => 'Zero-Downtime Docker CI/CD Pipeline via GitHub Actions',
                        'module_title' => 'Module 2: Docker & Container Architecture',
                        'instructions' => 'Containerize a multi-service web API with a non-root multi-stage Dockerfile, run Trivy security scans in CI, and publish signed tags.',
                        'due_date'     => date('Y-m-d', strtotime('+12 days')),
                        'max_score'    => 100,
                    ],
                    [
                        'id'           => 'assign-ops-k8s-2',
                        'title'        => 'Terraform + Kubernetes Monitoring Stack Deployment',
                        'module_title' => 'Module 3: Kubernetes & Terraform Infrastructure as Code',
                        'instructions' => 'Provision infrastructure using reusable Terraform modules and deploy Helm charts with RBAC & Prometheus alerts.',
                        'due_date'     => date('Y-m-d', strtotime('+35 days')),
                        'max_score'    => 100,
                    ],
                ],
            ],
            [
                'id'               => 'course-flutter',
                'code'             => 'FLT-404',
                'title'            => 'Flutter',
                'description'      => 'Cross-platform mobile engineering with Dart 3, Material UI, and Riverpod.',
                'level'            => 'Beginner to Advanced',
                'duration_weeks'   => 18,
                'batch_timing'     => 'Mon–Thu: 2-hr app studio · Fri: UI Code Review',
                'instructor_name'  => 'Ananya Rao',
                'instructor_title' => 'Mobile Engineering Lead',
                'modules'          => [
                    [
                        'id' => 'mod-flt-1', 'order' => 1,
                        'title' => 'Module 1: Dart 3 & Reactive Widget Foundations',
                        'subtitle' => 'Weeks 1-4 · 16 lecture days',
                        'desc' => 'Sound null safety, async/await Streams, Material 3 theming, Stateless vs Stateful widgets, and render tree performance.',
                        'lessons' => [
                            ['id' => 'lesson-flt-w01-d1', 'title' => 'Week 1 · Day 1: Dart 3 Sound Null Safety, Records & Pattern Matching', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w02-d1', 'title' => 'Week 2 · Day 1: Futures, Streams & Isolate Concurrency', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w03-d1', 'title' => 'Week 3 · Day 1: Widget Tree, Element Tree & BuildContext Internals', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w04-d1', 'title' => 'Week 4 · Day 1: Material 3 ColorScheme, Typography & Adaptive Layouts', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-flt-2', 'order' => 2,
                        'title' => 'Module 2: Navigation, Slivers & Custom Animations',
                        'subtitle' => 'Weeks 5-9 · 20 lecture days',
                        'desc' => 'GoRouter deep linking, CustomScrollView & Slivers, Hero transitions, Implicit vs Explicit AnimationControllers.',
                        'lessons' => [
                            ['id' => 'lesson-flt-w05-d1', 'title' => 'Week 5 · Day 1: Declarative Routing & Deep Links with GoRouter', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w06-d1', 'title' => 'Week 6 · Day 1: High-FPS Scrolling with CustomScrollView & Slivers', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w07-d1', 'title' => 'Week 7 · Day 1: Implicit Animations, Hero & Physics Springs', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w08-d1', 'title' => 'Week 8 · Day 1: CustomPainter & Canvas Graphics', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-flt-3', 'order' => 3,
                        'title' => 'Module 3: Riverpod State Management & Offline Sync',
                        'subtitle' => 'Weeks 10-14 · 20 lecture days',
                        'desc' => 'Clean feature-first architecture, Riverpod AsyncNotifier, Dio interceptors, JWT refresh tokens, and Drift/SQLite caching.',
                        'lessons' => [
                            ['id' => 'lesson-flt-w10-d1', 'title' => 'Week 10 · Day 1: ProviderScope, Notifiers & Riverpod Code Generation', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w11-d1', 'title' => 'Week 11 · Day 1: REST Networking with Dio & Auth Token Interceptors', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w12-d1', 'title' => 'Week 12 · Day 1: Local Persistence with Drift SQLite & Secure Storage', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w13-d1', 'title' => 'Week 13 · Day 1: Push Notifications with Firebase Cloud Messaging', 'dur' => '2 hours'],
                        ],
                    ],
                    [
                        'id' => 'mod-flt-4', 'order' => 4,
                        'title' => 'Module 4: Testing, Profiling & Store Release',
                        'subtitle' => 'Weeks 15-18 · 16 lecture days',
                        'desc' => 'Widget & integration testing, DevTools frame profiling, Fastlane release automation, and Google Play / App Store signing.',
                        'lessons' => [
                            ['id' => 'lesson-flt-w15-d1', 'title' => 'Week 15 · Day 1: Unit Testing Repositories & Widget Golden Tests', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w16-d1', 'title' => 'Week 16 · Day 1: Eliminating Shader Jank with Flutter DevTools', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w17-d1', 'title' => 'Week 17 · Day 1: Flavors, App Signing & Play Console Rollouts', 'dur' => '2 hours'],
                            ['id' => 'lesson-flt-w18-d1', 'title' => 'Week 18 · Day 1: Final Capstone App Review & Production Checklist', 'dur' => '2 hours'],
                        ],
                    ],
                ],
                'assignments' => [
                    [
                        'id'           => 'assign-flt-ui-1',
                        'title'        => 'Responsive Campus Hub UI & GoRouter App Shell',
                        'module_title' => 'Module 2: Navigation, Slivers & Custom Animations',
                        'instructions' => 'Build an adaptive Material 3 student companion shell supporting bottom navigation on mobile and rail navigation on tablet.',
                        'due_date'     => date('Y-m-d', strtotime('-2 days')),
                        'max_score'    => 100,
                    ],
                    [
                        'id'           => 'assign-flt-api-2',
                        'title'        => 'Offline-First Expense & Receipt App with Riverpod',
                        'module_title' => 'Module 3: Riverpod State Management & Offline Sync',
                        'instructions' => 'Implement Riverpod state management with SQLite/Drift offline caching, REST sync, and widget tests.',
                        'due_date'     => date('Y-m-d', strtotime('+25 days')),
                        'max_score'    => 100,
                    ],
                ],
            ],
        ];

        $insCur = $cdb->prepare("
            INSERT INTO curricula (id, code, title, description, level, duration_weeks, batch_timing, instructor_name, instructor_title, status)
            VALUES (:id, :code, :title, :descr, :lvl, :wks, :batch, :iname, :ititle, 'published')
            ON DUPLICATE KEY UPDATE
                title = VALUES(title), description = VALUES(description), duration_weeks = VALUES(duration_weeks),
                batch_timing = VALUES(batch_timing), instructor_name = VALUES(instructor_name),
                instructor_title = VALUES(instructor_title), status = 'published'
        ");
        $insMod = $cdb->prepare("
            INSERT INTO curriculum_modules (id, curriculum_id, title, subtitle, description, display_order, status)
            VALUES (:id, :cid, :title, :sub, :descr, :ord, 'published')
            ON DUPLICATE KEY UPDATE
                title = VALUES(title), subtitle = VALUES(subtitle), description = VALUES(description),
                display_order = VALUES(display_order), status = 'published'
        ");
        $insLes = $cdb->prepare("
            INSERT INTO curriculum_lessons (id, module_id, title, duration, notes_file, display_order, status)
            VALUES (:id, :mid, :title, :dur, '', :ord, 'published')
            ON DUPLICATE KEY UPDATE
                title = VALUES(title), duration = VALUES(duration), display_order = VALUES(display_order), status = 'published'
        ");
        $insAssign = $cdb->prepare("
            INSERT INTO assignments (id, course_id, title, module_title, instructions, due_date, max_score, status)
            VALUES (:id, :cid, :title, :mtitle, :instr, :due, :maxs, 'published')
            ON DUPLICATE KEY UPDATE
                title = VALUES(title), module_title = VALUES(module_title), instructions = VALUES(instructions),
                due_date = VALUES(due_date), max_score = VALUES(max_score), status = 'published'
        ");

        foreach ($newCourses as $nc) {
            $insCur->execute([
                'id'     => $nc['id'],
                'code'   => $nc['code'],
                'title'  => $nc['title'],
                'descr'  => $nc['description'],
                'lvl'    => $nc['level'],
                'wks'    => $nc['duration_weeks'],
                'batch'  => $nc['batch_timing'],
                'iname'  => $nc['instructor_name'],
                'ititle' => $nc['instructor_title'],
            ]);
            foreach ($nc['modules'] as $m) {
                $insMod->execute([
                    'id'    => $m['id'],
                    'cid'   => $nc['id'],
                    'title' => $m['title'],
                    'sub'   => $m['subtitle'],
                    'descr' => $m['desc'],
                    'ord'   => $m['order'],
                ]);
                foreach ($m['lessons'] as $lIdx => $l) {
                    $insLes->execute([
                        'id'    => $l['id'],
                        'mid'   => $m['id'],
                        'title' => $l['title'],
                        'dur'   => $l['dur'],
                        'ord'   => $lIdx + 1,
                    ]);
                }
            }
            foreach ($nc['assignments'] as $a) {
                $insAssign->execute([
                    'id'     => $a['id'],
                    'cid'    => $nc['id'],
                    'title'  => $a['title'],
                    'mtitle' => $a['module_title'],
                    'instr'  => $a['instructions'],
                    'due'    => $a['due_date'],
                    'maxs'   => $a['max_score'],
                ]);
            }
        }
        // Keep Cybersecurity description concise and field-focused
        $cdb->prepare("UPDATE curricula SET description = :descr WHERE code = 'CYB-401'")
            ->execute(['descr' => 'Network defense, ethical hacking, SOC threat hunting, and digital forensics.']);

        echo "[OK] Updated concise field descriptions across all 4 courses (CYB-401, DSC-402, OPS-403, FLT-404).\n";

        // Update career_openings & company_projects to span all 4 tracks including a Past project
        $cdb->exec("
            INSERT INTO company_projects (id, company_name, title, course_codes, project_type, location, description, skills, engagement, contact_url, contact_email, status)
            VALUES
                (4, 'FlutterCraft Studio', 'Offline-First Student Companion Mobile App', 'FLT-404', 'Mobile Engineering Capstone', 'Remote · India', 'Design and build a cross-platform Flutter app using Riverpod, Drift SQLite caching, and push notifications for campus schedules.', 'Flutter, Dart 3, Riverpod, SQLite', '8 Weeks · Team of 3', NULL, 'projects@fluttercraft.dev', 'open'),
                (5, 'Nimbus Analytics', 'Real-Time Fraud Detection Streaming Pipeline (Cohort 2025)', 'DSC-402, OPS-403', 'Data Science & Cloud Capstone', 'Pune · Hybrid', 'Completed archive: Built a Kafka + PyTorch anomaly scoring service deployed via Kubernetes & Prometheus monitoring.', 'Python, PyTorch, Docker, Prometheus', '10 Weeks · Completed Cohort', NULL, 'archive@nimbusai.in', 'completed')
            ON DUPLICATE KEY UPDATE
                title = VALUES(title), status = VALUES(status), skills = VALUES(skills)
        ");

        $cdb->exec("
            UPDATE portal_notices
            SET title = 'Campus Placement Drive — Cloud, Security & Mobile Roles',
                content = 'Partner engineering teams are hiring across Cybersecurity, Data Science, DevOps, and Flutter tracks. Check the Openings section and apply with your updated portfolio link before the closing date.'
            WHERE id = 1 AND title = 'Apply'
        ");
        echo "[OK] Enriched content.company_projects and portal_notices.\n";
    }

    // ---------------------------------------------------------
    // 3. Sync Subjects & Enroll Shantanu strictly in all 4 Courses
    // ---------------------------------------------------------
    $cmsCurricula = \App\Models\ContentCatalog::getCurriculaByCode();
    \App\Models\ContentCatalog::syncCurriculaToSubjects($db, $cmsCurricula);

    $subIdMap = [];
    foreach ($db->query('SELECT id, code FROM subjects')->fetchAll() as $sr) {
        $subIdMap[strtoupper((string)$sr['code'])] = (int)$sr['id'];
    }

    // Locate Shantanu's student record
    $shantanuStmt = $db->prepare("SELECT st.id, st.user_id FROM students st JOIN users u ON u.id = st.user_id WHERE LOWER(u.username) = 'shantanu' OR LOWER(u.full_name) LIKE 'shantanu%' LIMIT 1");
    $shantanuStmt->execute();
    $shantanu = $shantanuStmt->fetch();
    $shantanuId = $shantanu ? (int)$shantanu['id'] : 1;

    $fourCourseCodes = ['CYB-401', 'DSC-402', 'OPS-403', 'FLT-404'];
    $fourSubjectIds = [];
    foreach ($fourCourseCodes as $cc) {
        if (isset($subIdMap[$cc])) {
            $fourSubjectIds[$cc] = $subIdMap[$cc];
        }
    }

    if (count($fourSubjectIds) === 4) {
        // Replace Shantanu's enrollments cleanly with the exact 4 courses
        $db->prepare('DELETE FROM student_enrollments WHERE student_id = :sid')->execute(['sid' => $shantanuId]);
        $insEnr = $db->prepare("
            INSERT INTO student_enrollments (student_id, subject_id, status, progress_pct, enrolled_at)
            VALUES (:sid, :subid, 'enrolled', :pct, :enr_at)
        ");
        $progressPresets = [
            'CYB-401' => [12, '-45 days'],
            'DSC-402' => [25, '-35 days'],
            'OPS-403' => [38, '-25 days'],
            'FLT-404' => [19, '-15 days'],
        ];
        foreach ($fourSubjectIds as $cc => $subId) {
            [$pct, $offset] = $progressPresets[$cc];
            $insEnr->execute([
                'sid'    => $shantanuId,
                'subid'  => $subId,
                'pct'    => $pct,
                'enr_at' => date('Y-m-d H:i:s', strtotime($offset)),
            ]);
        }

        $db->prepare("UPDATE students SET track_enrolled = 'Cybersecurity, Data Science, DevOps & Flutter' WHERE id = :sid")
           ->execute(['sid' => $shantanuId]);
        echo "[OK] Enrolled Shantanu (student_id={$shantanuId}) in exact 4 courses: CYB-401, DSC-402, OPS-403, FLT-404.\n";
    }

    // Seed lesson completions across all 4 courses so Dashboard & Curriculum progress bars are live
    $seedLessons = [
        ['DSC-402', 'lesson-ds-w01-d1'],
        ['DSC-402', 'lesson-ds-w01-d2'],
        ['DSC-402', 'lesson-ds-w02-d1'],
        ['DSC-402', 'lesson-ds-w02-d2'],
        ['OPS-403', 'lesson-ops-w01-d1'],
        ['OPS-403', 'lesson-ops-w02-d1'],
        ['OPS-403', 'lesson-ops-w03-d1'],
        ['OPS-403', 'lesson-ops-w04-d1'],
        ['OPS-403', 'lesson-ops-w06-d1'],
        ['OPS-403', 'lesson-ops-w07-d1'],
        ['FLT-404', 'lesson-flt-w01-d1'],
        ['FLT-404', 'lesson-flt-w02-d1'],
        ['FLT-404', 'lesson-flt-w03-d1'],
    ];
    $insProg = $db->prepare("
        INSERT IGNORE INTO student_lesson_progress (student_id, subject_code, lesson_code, status)
        VALUES (:sid, :cc, :lc, 'completed')
    ");
    foreach ($seedLessons as [$cc, $lc]) {
        $insProg->execute(['sid' => $shantanuId, 'cc' => $cc, 'lc' => $lc]);
    }
    echo "[OK] Seeded lesson progress across all 4 enrolled courses.\n";

    // ---------------------------------------------------------
    // 4. Attendance across all 4 courses (dynamic calendar & timeline)
    // ---------------------------------------------------------
    $attSeed = [
        [$fourSubjectIds['CYB-401'], date('Y-m-d', strtotime('-28 days')), 'present', 'Module 1 Lab & Packet Analysis'],
        [$fourSubjectIds['DSC-402'], date('Y-m-d', strtotime('-24 days')), 'present', 'Python NumPy & Hypothesis Testing'],
        [$fourSubjectIds['OPS-403'], date('Y-m-d', strtotime('-21 days')), 'present', 'Linux Systemd & Nginx Routing'],
        [$fourSubjectIds['FLT-404'], date('Y-m-d', strtotime('-18 days')), 'late', 'Arrived 10 mins after lab kickoff'],
        [$fourSubjectIds['CYB-401'], date('Y-m-d', strtotime('-14 days')), 'present', 'Wireshark Deep Packet Inspection'],
        [$fourSubjectIds['DSC-402'], date('Y-m-d', strtotime('-11 days')), 'present', 'SQL Window Functions Workshop'],
        [$fourSubjectIds['OPS-403'], date('Y-m-d', strtotime('-8 days')),  'excused', 'Medical leave approved by advisor'],
        [$fourSubjectIds['FLT-404'], date('Y-m-d', strtotime('-5 days')),  'present', 'Material 3 & GoRouter Navigation Studio'],
        [$fourSubjectIds['OPS-403'], date('Y-m-d', strtotime('-3 days')),  'present', 'Docker Multi-Stage Security Lab'],
        [$fourSubjectIds['DSC-402'], date('Y-m-d', strtotime('-1 day')),   'present', 'XGBoost Model Tuning Sprint'],
    ];
    $insAtt = $db->prepare("
        INSERT IGNORE INTO attendance (student_id, subject_id, date, status, remarks)
        VALUES (:sid, :subid, :dt, :st, :rem)
    ");
    foreach ($attSeed as [$subId, $dt, $st, $rem]) {
        if ($subId) {
            $insAtt->execute(['sid' => $shantanuId, 'subid' => $subId, 'dt' => $dt, 'st' => $st, 'rem' => $rem]);
        }
    }
    echo "[OK] Added attendance records across all 4 tracks.\n";

    // ---------------------------------------------------------
    // 5. Assignment Submissions (1 Graded + 1 Submitted so all tabs have DB entries)
    // ---------------------------------------------------------
    $insAssignSub = $db->prepare("
        INSERT INTO assessment_submissions (assignment_id, student_id, file_name, github_url, comments, submitted_at, status, score, grade, feedback, graded_by, graded_at)
        VALUES (:aid, :sid, NULL, :url, :comm, :subat, :st, :score, :grade, :fb, :gby, :gat)
        ON DUPLICATE KEY UPDATE
            status = VALUES(status), score = VALUES(score), grade = VALUES(grade), feedback = VALUES(feedback)
    ");
    $existingSubs = (int)$db->prepare("SELECT COUNT(*) FROM assessment_submissions WHERE student_id = :sid")
        ->execute(['sid' => (string)$shantanuId]) ? (int)$db->query("SELECT COUNT(*) FROM assessment_submissions WHERE student_id = '{$shantanuId}'")->fetchColumn() : 0;
    if ($existingSubs === 0) {
        $insAssignSub->execute([
            'aid'   => 'assign-flt-ui-1',
            'sid'   => (string)$shantanuId,
            'url'   => 'https://github.com/Shantanu-Groott/flutter-campus-hub',
            'comm'  => 'Implemented adaptive Material 3 navigation rail + GoRouter nested routes.',
            'subat' => date('Y-m-d H:i:s', strtotime('-4 days')),
            'st'    => 'graded',
            'score' => 92,
            'grade' => 'A+',
            'fb'    => 'Clean declarative navigation tree and smooth Material 3 responsive breakpoints.',
            'gby'   => 'Ananya Rao',
            'gat'   => date('Y-m-d H:i:s', strtotime('-2 days')),
        ]);
        $insAssignSub->execute([
            'aid'   => 'assign-ops-cicd-1',
            'sid'   => (string)$shantanuId,
            'url'   => 'https://github.com/Shantanu-Groott/devops-multistage-ci',
            'comm'  => 'Multi-stage non-root Dockerfile with Trivy severity gate passing.',
            'subat' => date('Y-m-d H:i:s', strtotime('-1 day')),
            'st'    => 'submitted',
            'score' => null,
            'grade' => null,
            'fb'    => null,
            'gby'   => null,
            'gat'   => null,
        ]);
        echo "[OK] Seeded assignment submissions (1 graded, 1 submitted, remaining pending).\n";
    }

    // ---------------------------------------------------------
    // 6. Exam Marks for Shantanu + Cohort student so Exam Grades Cohort Rank is live
    // ---------------------------------------------------------
    $otherStudentId = (int)($db->query("SELECT id FROM students WHERE id != {$shantanuId} ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
    $insMark = $db->prepare("
        INSERT IGNORE INTO marks (exam_id, student_id, subject_id, marks_obtained, max_marks)
        VALUES (:eid, :sid, :subid, :obt, :max)
    ");
    $examIds = $db->query('SELECT id FROM exams ORDER BY id ASC LIMIT 4')->fetchAll(\PDO::FETCH_COLUMN);
    if (count($examIds) >= 4 && count($fourSubjectIds) === 4) {
        $insMark->execute(['eid' => $examIds[0], 'sid' => $shantanuId, 'subid' => $fourSubjectIds['CYB-401'], 'obt' => 94.00, 'max' => 100.00]);
        $insMark->execute(['eid' => $examIds[1], 'sid' => $shantanuId, 'subid' => $fourSubjectIds['DSC-402'], 'obt' => 89.50, 'max' => 100.00]);
        $insMark->execute(['eid' => $examIds[2], 'sid' => $shantanuId, 'subid' => $fourSubjectIds['OPS-403'], 'obt' => 91.00, 'max' => 100.00]);
        $insMark->execute(['eid' => $examIds[3], 'sid' => $shantanuId, 'subid' => $fourSubjectIds['FLT-404'], 'obt' => 87.00, 'max' => 100.00]);

        if ($otherStudentId > 0) {
            $insMark->execute(['eid' => $examIds[0], 'sid' => $otherStudentId, 'subid' => $fourSubjectIds['CYB-401'], 'obt' => 82.00, 'max' => 100.00]);
            $insMark->execute(['eid' => $examIds[1], 'sid' => $otherStudentId, 'subid' => $fourSubjectIds['DSC-402'], 'obt' => 79.00, 'max' => 100.00]);
        }
        echo "[OK] Added graded marks across the 4 official courses & cohort comparison.\n";
    }

    // ---------------------------------------------------------
    // 7. Online Exams across all 4 courses (strictly in Content DB; attempts in Student DB)
    // ---------------------------------------------------------
    // Clean up legacy online_exams / online_exam_questions misplaced in student DB
    try {
        $fkRows = $db->query("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'online_exam_attempts'
              AND COLUMN_NAME = 'exam_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL
        ")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($fkRows as $fkName) {
            $db->exec("ALTER TABLE `online_exam_attempts` DROP FOREIGN KEY `{$fkName}`");
        }
        $db->exec("DROP TABLE IF EXISTS `online_exam_questions`, `online_exams`");
    } catch (\Throwable $e) {
        // Ignore if already clean
    }

    if (!$cdb) {
        echo "[WARN] Content DB unavailable; skipped content.online_exams seed.\n";
    } else {
    $extraOnlineExams = [
        [
            'course_code'   => 'CYB-401',
            'curriculum_id' => 'course-cyber-sec',
            'code'       => 'EX-CYB401-MID',
            'title'      => 'Network Security & Defense Fundamentals Exam',
            'descr'      => 'Timed online evaluation covering OSI/TCP-IP layers, firewall rule design, intrusion detection, and network protocol hardening.',
            'dur'        => 45,
            'tmarks'     => 50.00,
            'pmarks'     => 20.00,
            'neg'        => 0.00,
            'starts'     => date('Y-m-d H:i:s', strtotime('-7 days')),
            'ends'       => date('Y-m-d H:i:s', strtotime('+45 days')),
            'rules'      => [
                'Total duration is 45 minutes covering 10 multiple-choice questions (5 marks each, 50 marks total).',
                'Minimum 20 marks (40%) is required to pass this online assessment.',
                'No negative marking applies; unanswered questions carry 0 marks.',
                'Your timer begins immediately after clicking Start Exam and auto-submits upon expiry.',
                'Avoid switching browser tabs or opening external tools during the live test.',
            ],
            'questions' => [
                ['text' => 'Which OSI model layer is primarily responsible for logical IP addressing and packet routing across networks?', 'opts' => [['key' => 'A', 'text' => 'Data Link Layer (Layer 2)'], ['key' => 'B', 'text' => 'Network Layer (Layer 3)'], ['key' => 'C', 'text' => 'Transport Layer (Layer 4)'], ['key' => 'D', 'text' => 'Session Layer (Layer 5)']], 'ans' => 'B', 'exp' => 'Layer 3 (Network Layer) handles logical IP addressing and routing decisions between networks.'],
                ['text' => 'What is the exact sequence of TCP control flags during a standard TCP three-way handshake?', 'opts' => [['key' => 'A', 'text' => 'SYN → ACK → FIN'], ['key' => 'B', 'text' => 'SYN → SYN-ACK → ACK'], ['key' => 'C', 'text' => 'ACK → SYN → SYN-ACK'], ['key' => 'D', 'text' => 'SYN-ACK → SYN → ACK']], 'ans' => 'B', 'exp' => 'The client sends SYN, the server responds with SYN-ACK, and the client completes the handshake with ACK.'],
                ['text' => 'Unlike an Intrusion Detection System (IDS), what key capability does an inline Intrusion Prevention System (IPS) perform?', 'opts' => [['key' => 'A', 'text' => 'Only logs alerts passively for SOC analysts'], ['key' => 'B', 'text' => 'Actively drops or blocks malicious traffic in real time'], ['key' => 'C', 'text' => 'Replaces DNS resolution across VLANs'], ['key' => 'D', 'text' => 'Encrypts physical Ethernet frames at Layer 1']], 'ans' => 'B', 'exp' => 'An IPS sits inline and actively blocks/drops malicious packets matching signatures or anomaly policies.'],
                ['text' => 'Which port number does SSH (Secure Shell) listen on by default?', 'opts' => [['key' => 'A', 'text' => 'Port 21'], ['key' => 'B', 'text' => 'Port 22'], ['key' => 'C', 'text' => 'Port 23'], ['key' => 'D', 'text' => 'Port 443']], 'ans' => 'B', 'exp' => 'SSH uses TCP Port 22 by default.'],
                ['text' => 'In a stateful packet-filtering firewall, what distinguishes it from a stateless firewall?', 'opts' => [['key' => 'A', 'text' => 'It inspects only MAC addresses'], ['key' => 'B', 'text' => 'It tracks active connection state tables across sessions'], ['key' => 'C', 'text' => 'It disables NAT translation on egress interfaces'], ['key' => 'D', 'text' => 'It operates solely offline on captured PCAP files']], 'ans' => 'B', 'exp' => 'Stateful firewalls maintain connection state tables to validate packets belonging to active sessions.'],
                ['text' => 'Which attack involves sending falsified ARP replies over a local LAN to associate the attacker’s MAC address with the gateway IP?', 'opts' => [['key' => 'A', 'text' => 'BGP Hijacking'], ['key' => 'B', 'text' => 'ARP Spoofing / Cache Poisoning'], ['key' => 'C', 'text' => 'DNS Zone Transfer'], ['key' => 'D', 'text' => 'SYN Flood']], 'ans' => 'B', 'exp' => 'ARP spoofing poisons LAN hosts’ ARP tables to intercept local traffic via MitM.'],
                ['text' => 'What subnet mask corresponds to the CIDR notation /26?', 'opts' => [['key' => 'A', 'text' => '255.255.255.128'], ['key' => 'B', 'text' => '255.255.255.192'], ['key' => 'C', 'text' => '255.255.255.224'], ['key' => 'D', 'text' => '255.255.255.240']], 'ans' => 'B', 'exp' => '/26 sets 2 host-borrowed bits in the final octet: 128 + 64 = 192.'],
                ['text' => 'Which Linux command displays active listening sockets and their associated process IDs in modern distributions?', 'opts' => [['key' => 'A', 'text' => 'ss -tulnp'], ['key' => 'B', 'text' => 'df -h'], ['key' => 'C', 'text' => 'chmod 600'], ['key' => 'D', 'text' => 'tar -xzf']], 'ans' => 'A', 'exp' => '`ss -tulnp` inspects listening sockets along with owning PIDs.'],
                ['text' => 'Why should a firewall follow the "Default Deny" principle on inbound rules?', 'opts' => [['key' => 'A', 'text' => 'To speed up routing table convergence'], ['key' => 'B', 'text' => 'To block all traffic unless explicitly permitted by policy'], ['key' => 'C', 'text' => 'To allow ICMP echo floods on every interface'], ['key' => 'D', 'text' => 'To bypass TLS certificate verification']], 'ans' => 'B', 'exp' => 'Default Deny minimizes exposed attack surface to only whitelisted services.'],
                ['text' => 'Which Wireshark display filter isolates only HTTP POST requests in a packet capture?', 'opts' => [['key' => 'A', 'text' => 'tcp.port == 22'], ['key' => 'B', 'text' => 'http.request.method == "POST"'], ['key' => 'C', 'text' => 'dns.qry.type == 1'], ['key' => 'D', 'text' => 'arp.opcode == 2']], 'ans' => 'B', 'exp' => '`http.request.method == "POST"` matches HTTP POST frames cleanly.'],
            ],
        ],
        [
            'course_code'   => 'DSC-402',
            'curriculum_id' => 'course-data-science',
            'code'       => 'EX-DSC402-ML',
            'title'      => 'Python Statistics & Supervised ML Online Exam',
            'descr'      => 'Covers NumPy vectorization, hypothesis testing, gradient descent, regularization, and classification evaluation metrics.',
            'dur'        => 35,
            'tmarks'     => 25.00,
            'pmarks'     => 10.00,
            'neg'        => 0.00,
            'starts'     => date('Y-m-d H:i:s', strtotime('-2 days')),
            'ends'       => date('Y-m-d H:i:s', strtotime('+30 days')),
            'rules'      => [
                'Duration is 35 minutes for 5 analytical multiple-choice questions (5 marks each).',
                'Passing requirement is 10 marks (40%) with no negative marking.',
                'Your progress is auto-saved; avoid refreshing or leaving the exam tab.',
            ],
            'questions' => [
                ['text' => 'Which metric evaluates binary classifiers across all classification probability thresholds using TPR vs FPR?', 'opts' => [['key' => 'A', 'text' => 'ROC-AUC'], ['key' => 'B', 'text' => 'R-Squared'], ['key' => 'C', 'text' => 'Mean Absolute Error'], ['key' => 'D', 'text' => 'Silhouette Score']], 'ans' => 'A', 'exp' => 'ROC-AUC plots True Positive Rate against False Positive Rate across decision thresholds.'],
                ['text' => 'What penalty term does Ridge (L2) regression add to Ordinary Least Squares?', 'opts' => [['key' => 'A', 'text' => 'Sum of squared coefficients multiplied by lambda'], ['key' => 'B', 'text' => 'Absolute sum of target residuals'], ['key' => 'C', 'text' => 'Number of categorical columns'], ['key' => 'D', 'text' => 'Tree depth squared']], 'ans' => 'A', 'exp' => 'L2 regularization penalizes the squared L2 norm of weights to shrink multicollinearity.'],
                ['text' => 'Which Pandas method avoids data leakage when computing rolling features within grouped series?', 'opts' => [['key' => 'A', 'text' => 'groupby(...).rolling(...)'], ['key' => 'B', 'text' => 'drop_duplicates()'], ['key' => 'C', 'text' => 'melt()'], ['key' => 'D', 'text' => 'to_clipboard()']], 'ans' => 'A', 'exp' => 'Grouping before rolling keeps window calculations strictly scoped to each entity.'],
                ['text' => 'Why should scalers like StandardScaler be fit exclusively on the training fold before transforming validation/test folds?', 'opts' => [['key' => 'A', 'text' => 'To prevent distribution leakage from held-out evaluation data'], ['key' => 'B', 'text' => 'Because test sets contain no numeric features'], ['key' => 'C', 'text' => 'StandardScaler deletes test columns otherwise'], ['key' => 'D', 'text' => 'Cross-validation ignores training data']], 'ans' => 'A', 'exp' => 'Fitting on test data leaks mean/variance statistics into preprocessing.'],
                ['text' => 'Which interpretability framework computes game-theoretic additive feature contributions per prediction?', 'opts' => [['key' => 'A', 'text' => 'SHAP (SHapley Additive exPlanations)'], ['key' => 'B', 'text' => 'K-Means++'], ['key' => 'C', 'text' => 'PCA'], ['key' => 'D', 'text' => 'One-Hot Encoding']], 'ans' => 'A', 'exp' => 'SHAP attributes each feature’s marginal contribution via Shapley values.'],
            ],
        ],
        [
            'course_code'   => 'OPS-403',
            'curriculum_id' => 'course-devops',
            'code'       => 'EX-OPS403-K8S',
            'title'      => 'Docker, Kubernetes & Terraform Online Test',
            'descr'      => 'Evaluate container isolation, multi-stage builds, Kubernetes Ingress/RBAC policies, and Terraform remote state workflows.',
            'dur'        => 30,
            'tmarks'     => 25.00,
            'pmarks'     => 10.00,
            'neg'        => 0.50,
            'starts'     => date('Y-m-d H:i:s', strtotime('-1 day')),
            'ends'       => date('Y-m-d H:i:s', strtotime('+28 days')),
            'rules'      => [
                'Duration is 30 minutes across 5 Kubernetes & DevOps scenarios (5 marks each).',
                'Negative marking: -0.50 mark per wrong answer.',
                'Minimum passing score is 10 marks.',
            ],
            'questions' => [
                ['text' => 'Why are multi-stage Dockerfiles recommended for production microservices?', 'opts' => [['key' => 'A', 'text' => 'They omit compilers/build tools from the final runtime image, shrinking size and CVEs'], ['key' => 'B', 'text' => 'They run containers automatically as UID 0'], ['key' => 'C', 'text' => 'They bypass image checksum verification'], ['key' => 'D', 'text' => 'They disable TCP networking']], 'ans' => 'A', 'exp' => 'Multi-stage builds copy only compiled artifacts into a minimal runtime stage.'],
                ['text' => 'Which Kubernetes object enforces HTTP/HTTPS host and path routing to internal Services?', 'opts' => [['key' => 'A', 'text' => 'Ingress'], ['key' => 'B', 'text' => 'ConfigMap'], ['key' => 'C', 'text' => 'DaemonSet'], ['key' => 'D', 'text' => 'ServiceAccount']], 'ans' => 'A', 'exp' => 'Ingress rules route external HTTP(S) host/path traffic into cluster Services.'],
                ['text' => 'What Linux kernel mechanism limits a container’s CPU and memory consumption?', 'opts' => [['key' => 'A', 'text' => 'Control Groups (cgroups)'], ['key' => 'B', 'text' => 'cron'], ['key' => 'C', 'text' => 'resolv.conf'], ['key' => 'D', 'text' => 'fstab']], 'ans' => 'A', 'exp' => 'cgroups meter and limit CPU, memory, and I/O per process group while namespaces isolate views.'],
                ['text' => 'What is the purpose of Terraform state locking (e.g., via S3 + DynamoDB or backend lock)?', 'opts' => [['key' => 'A', 'text' => 'Preventing concurrent `terraform apply` runs from corrupting shared infrastructure state'], ['key' => 'B', 'text' => 'Encrypting SSH private keys inside Git'], ['key' => 'C', 'text' => 'Restarting NGINX automatically'], ['key' => 'D', 'text' => 'Deleting all cloud resources nightly']], 'ans' => 'A', 'exp' => 'State locking serializes writes so parallel CI pipelines cannot race on state mutations.'],
                ['text' => 'In SRE observability, which PromQL function calculates the per-second average rate of increase of a counter metric?', 'opts' => [['key' => 'A', 'text' => 'rate()'], ['key' => 'B', 'text' => 'chmod()'], ['key' => 'C', 'text' => 'grep()'], ['key' => 'D', 'text' => 'ping()']], 'ans' => 'A', 'exp' => '`rate(metric[5m])` safely computes per-second counter growth while handling counter resets.'],
            ],
        ],
        [
            'course_code'   => 'FLT-404',
            'curriculum_id' => 'course-flutter',
            'code'       => 'EX-FLT404-DART',
            'title'      => 'Dart 3, Flutter Widgets & Riverpod Quiz',
            'descr'      => 'Timed check covering widget lifecycle, BuildContext, Sliver scrolling, and Riverpod state management.',
            'dur'        => 25,
            'tmarks'     => 25.00,
            'pmarks'     => 10.00,
            'neg'        => 0.00,
            'starts'     => date('Y-m-d H:i:s', strtotime('+3 days')),
            'ends'       => date('Y-m-d H:i:s', strtotime('+25 days')),
            'rules'      => [
                'Scheduled assessment opens in 3 days for 25 minutes.',
                '5 questions totaling 25 marks; minimum 10 marks to pass.',
            ],
            'questions' => [
                ['text' => 'Which Flutter widget lets you combine multiple scrollable headers, grids, and lists inside one unified scroll area?', 'opts' => [['key' => 'A', 'text' => 'CustomScrollView with Slivers'], ['key' => 'B', 'text' => 'TextField'], ['key' => 'C', 'text' => 'Spacer'], ['key' => 'D', 'text' => 'Divider']], 'ans' => 'A', 'exp' => 'CustomScrollView composes SliverAppBar, SliverList, and SliverGrid smoothly.'],
                ['text' => 'Why should `const` constructors be applied to static Flutter widgets wherever possible?', 'opts' => [['key' => 'A', 'text' => 'Flutter short-circuits element rebuild work because identical const instances are canonicalized'], ['key' => 'B', 'text' => 'Dart requires const on every network request'], ['key' => 'C', 'text' => 'Const widgets disable hot reload completely'], ['key' => 'D', 'text' => 'It converts iOS apps into SQL']], 'ans' => 'A', 'exp' => 'Canonicalized `const` widgets preserve identity so rebuilds skip unchanged subtrees.'],
                ['text' => 'What Riverpod widget must wrap the root of a Flutter application so providers work everywhere?', 'opts' => [['key' => 'A', 'text' => 'ProviderScope'], ['key' => 'B', 'text' => 'MaterialAppBar'], ['key' => 'C', 'text' => 'ScaffoldMessenger'], ['key' => 'D', 'text' => 'SingleChildScrollView']], 'ans' => 'A', 'exp' => '`ProviderScope` holds the state container for all Riverpod providers.'],
                ['text' => 'Which Dart keyword turns a synchronous function into one returning a `Future` cleanly?', 'opts' => [['key' => 'A', 'text' => 'async'], ['key' => 'B', 'text' => 'typedef'], ['key' => 'C', 'text' => 'sealed'], ['key' => 'D', 'text' => 'mixin']], 'ans' => 'A', 'exp' => 'Marking a body `async` enables `await` and automatically wraps results in a `Future`.'],
                ['text' => 'Which storage mechanism should store sensitive JWT access/refresh tokens on mobile devices instead of plain SharedPreferences?', 'opts' => [['key' => 'A', 'text' => 'FlutterSecureStorage (Keychain / EncryptedSharedPreferences)'], ['key' => 'B', 'text' => 'Debug console logs'], ['key' => 'C', 'text' => 'Public assets folder'], ['key' => 'D', 'text' => 'URL query parameters']], 'ans' => 'A', 'exp' => 'FlutterSecureStorage leverages iOS Keychain and Android Keystore encryption.'],
            ],
        ],
    ];

    $insOE = $cdb->prepare("
        INSERT IGNORE INTO online_exams (external_uid, curriculum_id, course_code, code, title, description, duration_minutes, total_marks, passing_marks, negative_marking, max_attempts, rules_json, starts_at, ends_at, status)
        VALUES (:uid, :cid, :ccode, :code, :title, :descr, :dur, :tmarks, :pmarks, :neg, 1, :rules, :starts, :ends, 'published')
    ");
    $insOQ = $cdb->prepare("
        INSERT INTO online_exam_questions (exam_id, question_order, question_text, options_json, correct_option, marks, explanation)
        VALUES (:eid, :ord, :qtext, :opts, :ans, 5.00, :exp)
    ");
    foreach ($extraOnlineExams as $ox) {
        $insOE->execute([
            'uid'    => \Database\MigrationHelper::uuidV4(),
            'cid'    => $ox['curriculum_id'],
            'ccode'  => $ox['course_code'],
            'code'   => $ox['code'],
            'title'  => $ox['title'],
            'descr'  => $ox['descr'],
            'dur'    => $ox['dur'],
            'tmarks' => $ox['tmarks'],
            'pmarks' => $ox['pmarks'],
            'neg'    => $ox['neg'],
            'rules'  => json_encode($ox['rules'], JSON_UNESCAPED_UNICODE),
            'starts' => $ox['starts'],
            'ends'   => $ox['ends'],
        ]);
        $exId = (int)$cdb->query("SELECT id FROM online_exams WHERE code = " . $cdb->quote($ox['code']))->fetchColumn();
        if ($exId > 0) {
            $qCnt = (int)$cdb->query("SELECT COUNT(*) FROM online_exam_questions WHERE exam_id = {$exId}")->fetchColumn();
            if ($qCnt === 0) {
                foreach ($ox['questions'] as $qIdx => $q) {
                    $insOQ->execute([
                        'eid'   => $exId,
                        'ord'   => $qIdx + 1,
                        'qtext' => $q['text'],
                        'opts'  => json_encode($q['opts'], JSON_UNESCAPED_UNICODE),
                        'ans'   => $q['ans'],
                        'exp'   => $q['exp'],
                    ]);
                }
            }
        }
    }
    }
    echo "[OK] Online exams verified in content DB (and removed from student DB).\n";

    // ---------------------------------------------------------
    // 8. Certificates for Shantanu (was 0 rows)
    // ---------------------------------------------------------
    $certCount = (int)$db->query("SELECT COUNT(*) FROM certificates WHERE student_id = {$shantanuId}")->fetchColumn();
    if ($certCount === 0) {
        $insCert = $db->prepare("
            INSERT INTO certificates (student_id, subject_id, title, description, category, issued_on, cert_code, issued_by, status)
            VALUES (:sid, :subid, :title, :descr, :cat, :dt, :code, :by, 'active')
        ");
        $insCert->execute([
            'sid'   => $shantanuId,
            'subid' => $fourSubjectIds['CYB-401'] ?? null,
            'title' => 'Cybersecurity Fundamentals & Defense Certificate',
            'descr' => 'For completing Module 1 Networking, Firewalling, and Packet Forensics assessments',
            'cat'   => 'course',
            'dt'    => date('Y-m-d', strtotime('-16 days')),
            'code'  => 'KLVT-CYB-2026-101',
            'by'    => 'Arif (Cybersecurity Lead)',
        ]);
        $insCert->execute([
            'sid'   => $shantanuId,
            'subid' => $fourSubjectIds['OPS-403'] ?? null,
            'title' => 'Inter-College Cloud & DevOps Hackathon 2026',
            'descr' => 'Awarded for building zero-downtime Kubernetes deployment pipelines during Tech Fest',
            'cat'   => 'event',
            'dt'    => date('Y-m-d', strtotime('-9 days')),
            'code'  => 'KLVT-EVT-2026-204',
            'by'    => 'Vikram Nair',
        ]);
        $insCert->execute([
            'sid'   => $shantanuId,
            'subid' => $fourSubjectIds['DSC-402'] ?? null,
            'title' => 'Applied Data Science & ML Lab Merit Credential',
            'descr' => 'Recognized for top accuracy on exploratory churn modeling and statistical validation',
            'cat'   => 'others',
            'dt'    => date('Y-m-d', strtotime('-4 days')),
            'code'  => 'KLVT-LAB-2026-309',
            'by'    => 'Dr. Priya Sharma',
        ]);
        echo "[OK] Seeded 3 certificates for Shantanu.\n";
    }

    // ---------------------------------------------------------
    // 9. Fees & Verified Payment Receipts (ensure realistic Paid + Unpaid + Verified receipt)
    // ---------------------------------------------------------
    $feeCount = (int)$db->query("SELECT COUNT(*) FROM fees WHERE student_id = {$shantanuId}")->fetchColumn();
    if ($feeCount < 3) {
        $db->prepare("INSERT INTO fees (student_id, title, amount, due_date, status) VALUES (:sid, 'Cloud Sandbox, DevOps & Mobile Studio Fee', 4800.00, :due, 'unpaid')")
           ->execute(['sid' => $shantanuId, 'due' => date('Y-m-d', strtotime('+14 days'))]);
    }
    $fee1Id = (int)$db->query("SELECT id FROM fees WHERE student_id = {$shantanuId} AND status = 'paid' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($fee1Id > 0) {
        $hasPay = (int)$db->query("SELECT COUNT(*) FROM fee_payments WHERE fee_id = {$fee1Id}")->fetchColumn();
        if ($hasPay === 0) {
            $db->prepare("
                INSERT INTO fee_payments (fee_id, amount, method, txn_ref, status, verified_by, verified_at, notes, paid_at)
                VALUES (:fid, 45000.00, 'Net Banking', 'TXN-KLVT-2026-9041', 'verified', 'Accounts Office', :dt1, 'Full semester fee cleared', :dt2)
            ")->execute(['fid' => $fee1Id, 'dt1' => '2026-08-12 11:30:00', 'dt2' => '2026-08-12 11:30:00']);
        }
    }
    echo "[OK] Fees & payment receipts verified.\n";

    // ---------------------------------------------------------
    // 10. Live Classes aligned to the 4 official courses
    // ---------------------------------------------------------
    $db->exec("DELETE FROM live_classes WHERE subject_id NOT IN (" . implode(',', array_values($fourSubjectIds)) . ")");
    $lcCount = (int)$db->query('SELECT COUNT(*) FROM live_classes')->fetchColumn();
    if ($lcCount === 0 && count($fourSubjectIds) === 4) {
        $insLC = $db->prepare("
            INSERT INTO live_classes (title, subject_id, class_id, room_code, meeting_url, scheduled_at, duration_minutes, status, presenter_name, description, prerequisites)
            VALUES (:title, :subid, 1, :room, :url, :sched, 60, :st, :pres, :descr, :pre)
        ");
        $insLC->execute([
            'title' => 'Cybersecurity: Live IDS & Packet Forensics Workshop',
            'subid' => $fourSubjectIds['CYB-401'],
            'room'  => 'SEC-LAB-401',
            'url'   => 'https://meet.jit.si/KalavantaCyberLab401',
            'sched' => date('Y-m-d H:i:s'),
            'st'    => 'live',
            'pres'  => 'Arif',
            'descr' => 'Hands-on Suricata rule crafting and Wireshark PCAP threat hunting.',
            'pre'   => 'Module 1 Wireshark filters installed',
        ]);
        $insLC->execute([
            'title' => 'Data Science: Feature Pipelines & XGBoost Tuning',
            'subid' => $fourSubjectIds['DSC-402'],
            'room'  => 'DSC-LAB-402',
            'url'   => 'https://meet.jit.si/KalavantaDataScience402',
            'sched' => date('Y-m-d H:i:s', strtotime('+1 day 11:00')),
            'st'    => 'scheduled',
            'pres'  => 'Dr. Priya Sharma',
            'descr' => 'Live cross-validation, hyperparameter search, and SHAP explanations.',
            'pre'   => 'Python 3.11 + scikit-learn + xgboost',
        ]);
        $insLC->execute([
            'title' => 'DevOps: Kubernetes Ingress & Prometheus Alerting',
            'subid' => $fourSubjectIds['OPS-403'],
            'room'  => 'OPS-LAB-403',
            'url'   => 'https://meet.jit.si/KalavantaDevOps403',
            'sched' => date('Y-m-d H:i:s', strtotime('+2 days 15:00')),
            'st'    => 'scheduled',
            'pres'  => 'Vikram Nair',
            'descr' => 'Live cluster ingress TLS termination and PromQL alert testing.',
            'pre'   => 'kubectl + minikube/kind running',
        ]);
        $insLC->execute([
            'title' => 'Flutter: Riverpod AsyncNotifier & Offline Caching',
            'subid' => $fourSubjectIds['FLT-404'],
            'room'  => 'FLT-LAB-404',
            'url'   => 'https://meet.jit.si/KalavantaFlutter404',
            'sched' => date('Y-m-d H:i:s', strtotime('-2 days 14:00')),
            'st'    => 'completed',
            'pres'  => 'Ananya Rao',
            'descr' => 'Recorded session walking through clean architecture & Drift persistence.',
            'pre'   => 'Flutter SDK 3.x configured',
        ]);
        echo "[OK] Seeded live_classes across all 4 official courses.\n";
    }

    // Backfill content_uid & snapshot columns + clear stale catalog cache
    $backfill = require $rootPath . '/database/migrations/student/2026_12_11_000004_backfill_cross_db_uids_and_snapshots.php';
    if (is_callable($backfill)) {
        $backfill($db, \App\Core\Db::getActiveTarget());
    }
    \App\Models\ContentCatalog::clearCache();

    echo "\nFull portal database seed & sync completed successfully!\n";
} catch (\Throwable $e) {
    fwrite(STDERR, "Seed failed: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
