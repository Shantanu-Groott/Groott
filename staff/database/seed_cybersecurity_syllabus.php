<?php
declare(strict_types=1);

/**
 * Seeds the "Quantum Upskill: Cybersecurity Track, Complete 9-Month Syllabus"
 * into the `content` database (curricula, curriculum_modules, curriculum_lessons, assignments).
 *
 * Idempotent: safe to re-run anytime.
 * Usage: php database/seed_cybersecurity_syllabus.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('CLI only.');
}

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/app/Core/Env.php';
\App\Core\Env::load(ROOT_PATH . '/.env');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    $baseDir = ROOT_PATH . '/app/';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

\App\Services\SchemaService::ensureContentTables();
$pdo = \App\Core\Database::content();

$curriculumId = 'course-cyber-sec';

$pdo->prepare(
    "INSERT INTO curricula (id, code, title, description, level, duration_weeks, batch_timing, instructor_name, instructor_title, status)
     VALUES (:id, :code, :title, :description, :level, :duration_weeks, :batch_timing, :instructor_name, :instructor_title, 'published')
     ON DUPLICATE KEY UPDATE
       code = VALUES(code),
       title = VALUES(title),
       description = VALUES(description),
       level = VALUES(level),
       duration_weeks = VALUES(duration_weeks),
       batch_timing = VALUES(batch_timing),
       instructor_name = VALUES(instructor_name),
       instructor_title = VALUES(instructor_title),
       status = 'published'"
)->execute([
    'id'               => $curriculumId,
    'code'             => 'CYB-401',
    'title'            => 'Cybersecurity',
    'description'      => 'Complete 9-month syllabus: 36 teaching weeks, 5 days/week (Days 1-4: 2-hour lectures, 144 lectures / 288 hours; Day 5: MCQ exam, 36 exam days). Modules: Networking & Security Fundamentals, Red Teaming, Blue Teaming, and Digital Forensics.',
    'level'            => 'Beginner to Advanced',
    'duration_weeks'   => 36,
    'batch_timing'     => 'Days 1-4: 2-hr lectures · Day 5: MCQ Exam',
    'instructor_name'  => 'Arif',
    'instructor_title' => 'Cybersecurity Lead Instructor',
]);

$modules = [
    [
        'id'            => 'mod-cyber-1',
        'title'         => 'Module 1: Networking and Security Fundamentals',
        'subtitle'      => 'Weeks 1-8 · 32 lecture days · 2 months',
        'description'   => 'Orientation, Linux/Windows networking, OSI/TCP-IP, IPv4/Subnetting/VLSM, Cisco IOS CLI, IPv6, VLANs, STP, routing, OSPF, DHCP/DNS, NAT, AAA, ACLs, VPNs, firewalls, IDS/IPS, Wireshark, and Module 1 capstone.',
        'display_order' => 1,
        'weeks'         => [
            1 => [
                'Orientation, Internet Basics and Windows Tools',
                'Linux Essentials for Networking',
                'Network Devices, OSI and TCP/IP Models',
                'Cabling, Ethernet and Switch Operation',
                'MCQ Exam',
            ],
            2 => [
                'IPv4 Addressing and Binary',
                'Subnetting 1',
                'Subnetting 2 and VLSM',
                'Transport and Application Protocols',
                'MCQ Exam',
            ],
            3 => [
                'Cisco IOS CLI',
                'IPv6',
                'VLANs and Trunking',
                'Inter-VLAN Routing and Layer 2 Troubleshooting',
                'MCQ Exam',
            ],
            4 => [
                'Spanning Tree Protocol',
                'EtherChannel and Layer 2 Security',
                'Routing Concepts and Static Routing',
                'Mid-Module Practical Test and OSPF Basics',
                'MCQ Exam',
            ],
            5 => [
                'OSPF in Practice and HSRP',
                'DHCP and DNS',
                'NAT and Device Management',
                'Security Concepts, Hardening and AAA',
                'MCQ Exam',
            ],
            6 => [
                'Access Control Lists',
                'Cryptography and VPNs',
                'Wireless and Secure Access',
                'Firewalls and DMZ',
                'MCQ Exam',
            ],
            7 => [
                'IDS/IPS and Scanning',
                'Wireshark for Security and Network Attacks',
                'Troubleshooting Method and Layer 1-2 Lab',
                'Troubleshooting Layer 3 to 7 Lab',
                'MCQ Exam',
            ],
            8 => [
                'Enterprise Design, WAN, Cloud and Automation Overview',
                'Capstone Build',
                'Final Practical Exam and Capstone Finishing',
                'Capstone Demos and Placement Preparation',
                'Final MCQ Exam (Module 1)',
            ],
        ],
    ],
    [
        'id'            => 'mod-cyber-2',
        'title'         => 'Module 2: Red Teaming',
        'subtitle'      => 'Weeks 9-19 · 44 lecture days · 2.5 months',
        'description'   => 'Ethical hacking, Kali lab, OSINT/recon, Nmap & vulnerability scanning, MITM/Layer 2/DoS/Wi-Fi attacks, password & Metasploit exploitation, privilege escalation, Active Directory, OWASP Top 10, API/CMS security, pentest reporting, and Red Team capstone.',
        'display_order' => 2,
        'weeks'         => [
            9 => [
                'Ethical Hacking, Laws and Rules of Engagement',
                'Pentest Phases and Kali Lab Setup',
                'Passive Recon and OSINT',
                'Active Recon and DNS Enumeration',
                'MCQ Exam',
            ],
            10 => [
                'Advanced Network Scanning with Nmap',
                'Service and Version Enumeration',
                'Vulnerability Assessment with Nessus and OpenVAS',
                'SMB, FTP, SSH and SNMP Enumeration',
                'MCQ Exam',
            ],
            11 => [
                'Sniffing and Packet Capture Attacks',
                'ARP Spoofing and Man-in-the-Middle',
                'DNS Spoofing and DHCP Attacks',
                'Attacking Network Services (SMB, FTP, Telnet, RDP)',
                'MCQ Exam',
            ],
            12 => [
                'Layer 2 Attacks (VLAN Hopping, STP, CAM Flooding)',
                'Denial of Service Attacks and Defences',
                'Firewall and IDS Evasion Basics',
                'Pivoting and Tunnelling',
                'MCQ Exam',
            ],
            13 => [
                'Wi-Fi Fundamentals and Monitor Mode',
                'WPA2 Handshake Capture and Cracking',
                'WPS, Evil Twin and Rogue AP Attacks',
                'WPA3 and Enterprise Wi-Fi Attacks',
                'MCQ Exam',
            ],
            14 => [
                'Password Attacks and Hash Cracking',
                'Exploitation Basics and Metasploit',
                'Payloads, Shells and Reverse Shells',
                'Buffer Overflow Basics',
                'MCQ Exam',
            ],
            15 => [
                'Windows Privilege Escalation',
                'Linux Privilege Escalation',
                'Post-Exploitation and Persistence',
                'Credential Dumping and Lateral Movement',
                'MCQ Exam',
            ],
            16 => [
                'Active Directory Basics and Enumeration',
                'Kerberos Attacks (Kerberoasting, AS-REP Roasting)',
                'NTLM Relay and Pass-the-Hash',
                'Domain Takeover Concepts and AD Defences',
                'MCQ Exam',
            ],
            17 => [
                'HTTP, Web Architecture and Burp Suite',
                'OWASP Top 10 Overview',
                'SQL Injection',
                'Cross-Site Scripting (XSS)',
                'MCQ Exam',
            ],
            18 => [
                'Authentication and Session Attacks',
                'Access Control Flaws, IDOR and CSRF',
                'File Upload, LFI/RFI and Command Injection',
                'API Security Testing and Bug Bounty Basics',
                'MCQ Exam',
            ],
            19 => [
                'WordPress and CMS Security Testing',
                'Social Engineering and Phishing Awareness',
                'Writing Professional Pentest Reports',
                'Red Team Capstone and Presentation',
                'Final MCQ Exam (Module 2)',
            ],
        ],
    ],
    [
        'id'            => 'mod-cyber-3',
        'title'         => 'Module 3: Blue Teaming',
        'subtitle'      => 'Weeks 20-28 · 36 lecture days · 2 months',
        'description'   => 'SOC workflow, MITRE ATT&CK/NIST/ISO 27001, Windows/Linux logs, Wazuh & Splunk SIEM, EDR/Sysmon, Zeek/Suricata, threat intelligence & hunting, malware analysis, IR playbooks, CIS/cloud/WAF defense, DPDP Act, and SOC simulations.',
        'display_order' => 3,
        'weeks'         => [
            20 => [
                'SOC Roles, Tiers and Workflow',
                'Security Frameworks (MITRE ATT&CK, NIST, ISO 27001)',
                'Cyber Kill Chain and Threat Landscape',
                'Log Basics and Log Sources',
                'MCQ Exam',
            ],
            21 => [
                'Windows Event Logs',
                'Linux and Network Device Logs',
                'SIEM Introduction and Architecture',
                'Wazuh Installation and Agents',
                'MCQ Exam',
            ],
            22 => [
                'Splunk Basics and Search Language',
                'Building Dashboards and Alerts',
                'Writing Detection Rules',
                'Alert Triage and False Positives',
                'MCQ Exam',
            ],
            23 => [
                'Endpoint Security and EDR Basics',
                'Sysmon and Windows Hardening',
                'Network Monitoring with Zeek and Suricata',
                'Firewall Log Analysis and Threat Blocking',
                'MCQ Exam',
            ],
            24 => [
                'Threat Intelligence Basics and Feeds',
                'Indicators of Compromise (IOCs)',
                'Threat Hunting Methods',
                'Hunting with MITRE ATT&CK',
                'MCQ Exam',
            ],
            25 => [
                'Malware Types and Behaviour',
                'Static Malware Analysis Basics',
                'Dynamic Malware Analysis in a Sandbox',
                'Phishing and Email Header Analysis',
                'MCQ Exam',
            ],
            26 => [
                'Incident Response Lifecycle',
                'IR Playbooks and Runbooks',
                'Containment, Eradication and Recovery',
                'Case Study: Ransomware Incident',
                'MCQ Exam',
            ],
            27 => [
                'Vulnerability Management Process',
                'Patch Management and Hardening Baselines (CIS)',
                'Cloud Security Basics (AWS and Azure Logs)',
                'Web Application Firewall and Defending Web Apps',
                'MCQ Exam',
            ],
            28 => [
                'Security Policies, Risk and Compliance (ISO 27001, DPDP Act)',
                'SOC Simulation 1: Detect',
                'SOC Simulation 2: Respond and Report',
                'Blue Team Capstone and Presentation',
                'Final MCQ Exam (Module 3)',
            ],
        ],
    ],
    [
        'id'            => 'mod-cyber-4',
        'title'         => 'Module 4: Digital Forensics',
        'subtitle'      => 'Weeks 29-36 · 32 lecture days · 2 months',
        'description'   => 'Cyber crime, chain of custody & IT Act, Autopsy/FTK Imager, NTFS/FAT/ext4, disk imaging & file carving, Windows/Linux/macOS & Volatility memory forensics, PCAP & web log forensics, Android/iOS/cloud forensics, financial/UPI & ransomware investigation, court testimony, and capstone.',
        'display_order' => 4,
        'weeks'         => [
            29 => [
                'Introduction to Digital Forensics and Cyber Crime',
                'Forensic Process, Evidence Handling and Chain of Custody',
                'Cyber Laws, IT Act and Admissible Evidence',
                'Forensic Lab Setup and Tools (Autopsy, FTK Imager)',
                'MCQ Exam',
            ],
            30 => [
                'Storage Devices and File Systems (NTFS, FAT, ext4)',
                'Disk Imaging and Write Blockers',
                'Hashing and Evidence Integrity',
                'Data Recovery and File Carving',
                'MCQ Exam',
            ],
            31 => [
                'Windows Registry Forensics',
                'User Activity, Prefetch and Jump Lists',
                'Windows Event Logs and Timeline Analysis',
                'Browser and Email Forensics',
                'MCQ Exam',
            ],
            32 => [
                'Linux and macOS Forensics',
                'Memory Forensics Basics',
                'Memory Analysis with Volatility',
                'Malware Artifacts in Memory',
                'MCQ Exam',
            ],
            33 => [
                'Network Traffic Capture and Analysis',
                'Analysing PCAPs with Wireshark and NetworkMiner',
                'Web Server and Log Forensics',
                'Investigating Intrusions with Logs',
                'MCQ Exam',
            ],
            34 => [
                'Android Forensics',
                'iOS Forensics Basics',
                'App Data and Messaging Analysis',
                'Cloud and Social Media Forensics',
                'MCQ Exam',
            ],
            35 => [
                'Anti-Forensics and Steganography',
                'Investigating Financial Fraud, UPI and Online Scams',
                'Ransomware and Malware Investigation',
                'Dark Web and Cryptocurrency Basics',
                'MCQ Exam',
            ],
            36 => [
                'Forensic Report Writing',
                'Expert Testimony and Court Procedure',
                'Forensic Capstone Investigation',
                'Final Review and Placement Preparation',
                'Final MCQ Exam (Full Course)',
            ],
        ],
    ],
];

$modStmt = $pdo->prepare(
    "INSERT INTO curriculum_modules (id, curriculum_id, title, subtitle, description, display_order, status)
     VALUES (:id, :curriculum_id, :title, :subtitle, :description, :display_order, 'published')
     ON DUPLICATE KEY UPDATE
       curriculum_id = VALUES(curriculum_id),
       title = VALUES(title),
       subtitle = VALUES(subtitle),
       description = VALUES(description),
       display_order = VALUES(display_order),
       status = 'published'"
);

$lessonStmt = $pdo->prepare(
    "INSERT INTO curriculum_lessons (id, module_id, title, duration, notes_file, display_order, status)
     VALUES (:id, :module_id, :title, :duration, :notes_file, :display_order, 'published')
     ON DUPLICATE KEY UPDATE
       module_id = VALUES(module_id),
       title = VALUES(title),
       duration = VALUES(duration),
       notes_file = VALUES(notes_file),
       display_order = VALUES(display_order),
       status = 'published'"
);

$moduleCount = 0;
$lessonCount = 0;

$pdo->beginTransaction();
try {
    foreach ($modules as $mod) {
        $modStmt->execute([
            'id'            => $mod['id'],
            'curriculum_id' => $curriculumId,
            'title'         => $mod['title'],
            'subtitle'      => $mod['subtitle'],
            'description'   => $mod['description'],
            'display_order' => $mod['display_order'],
        ]);
        $moduleCount++;

        $order = 1;
        foreach ($mod['weeks'] as $weekNum => $days) {
            foreach ($days as $dayIdx => $topic) {
                $dayNum = $dayIdx + 1;
                $lessonId = sprintf('lesson-cyber-w%02d-d%d', $weekNum, $dayNum);
                $duration = $dayNum === 5 ? 'MCQ Exam' : '2 hours';
                $lessonTitle = sprintf('Week %d · Day %d: %s', $weekNum, $dayNum, $topic);

                $lessonStmt->execute([
                    'id'            => $lessonId,
                    'module_id'     => $mod['id'],
                    'title'         => $lessonTitle,
                    'duration'      => $duration,
                    'notes_file'    => '',
                    'display_order' => $order++,
                ]);
                $lessonCount++;
            }
        }
    }

    // Seed the 4 Module Final MCQ Exams as published assessments
    $assessments = [
        [
            'id'           => 'assign-cyber-mod1-final',
            'course_id'    => $curriculumId,
            'title'        => 'Module 1 Final MCQ Exam & Capstone Demo',
            'module_title' => 'Module 1: Networking and Security Fundamentals (Weeks 1-8)',
            'instructions' => 'Complete the Week 8 Capstone Build, final practical exam, and Module 1 Final MCQ Exam.',
            'due_date'     => date('Y-m-d', strtotime('+8 weeks')),
            'max_score'    => 100,
        ],
        [
            'id'           => 'assign-cyber-mod2-final',
            'course_id'    => $curriculumId,
            'title'        => 'Module 2 Final MCQ Exam & Red Team Pentest Report',
            'module_title' => 'Module 2: Red Teaming (Weeks 9-19)',
            'instructions' => 'Submit the professional pentest report, Red Team Capstone presentation, and complete the Module 2 Final MCQ Exam.',
            'due_date'     => date('Y-m-d', strtotime('+19 weeks')),
            'max_score'    => 100,
        ],
        [
            'id'           => 'assign-cyber-mod3-final',
            'course_id'    => $curriculumId,
            'title'        => 'Module 3 Final MCQ Exam & SOC Simulation Report',
            'module_title' => 'Module 3: Blue Teaming (Weeks 20-28)',
            'instructions' => 'Complete SOC Simulation 1 (Detect) & 2 (Respond and Report), Blue Team Capstone, and Module 3 Final MCQ Exam.',
            'due_date'     => date('Y-m-d', strtotime('+28 weeks')),
            'max_score'    => 100,
        ],
        [
            'id'           => 'assign-cyber-mod4-final',
            'course_id'    => $curriculumId,
            'title'        => 'Full Course Final MCQ Exam & Forensic Capstone Investigation',
            'module_title' => 'Module 4: Digital Forensics (Weeks 29-36)',
            'instructions' => 'Deliver the Forensic Capstone Investigation, forensic report, and complete the Full Course Final MCQ Exam.',
            'due_date'     => date('Y-m-d', strtotime('+36 weeks')),
            'max_score'    => 100,
        ],
    ];

    $assignStmt = $pdo->prepare(
        "INSERT INTO assignments (id, course_id, title, module_title, instructions, due_date, max_score, status)
         VALUES (:id, :course_id, :title, :module_title, :instructions, :due_date, :max_score, 'published')
         ON DUPLICATE KEY UPDATE
           course_id = VALUES(course_id),
           title = VALUES(title),
           module_title = VALUES(module_title),
           instructions = VALUES(instructions),
           max_score = VALUES(max_score)"
    );
    foreach ($assessments as $a) {
        $assignStmt->execute($a);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "Seeded curriculum [{$curriculumId}]: {$moduleCount} modules, {$lessonCount} daily lessons, " . count($assessments) . " module exams.\n";
