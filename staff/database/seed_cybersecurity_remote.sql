-- ====================================================
-- Cybersecurity (9-Month / 36-Week Syllabus)
-- Target DB: groott_o1_content (Content Database)
-- Import via phpMyAdmin -> Import tab (idempotent)
-- ====================================================

-- ====================================================
-- 3. CONTENT DATABASE (groott_o1_content)
-- Stores curricula, modules, lessons, assessments,
-- notices, career openings, projects, and settings.
-- ====================================================

CREATE TABLE IF NOT EXISTS `curricula` (
  `id` VARCHAR(64) PRIMARY KEY,
  `code` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `level` VARCHAR(64) NOT NULL DEFAULT '',
  `duration_weeks` INT NOT NULL DEFAULT 0,
  `batch_timing` VARCHAR(128) NOT NULL DEFAULT '',
  `instructor_name` VARCHAR(128) NOT NULL DEFAULT '',
  `instructor_title` VARCHAR(128) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `curriculum_modules` (
  `id` VARCHAR(64) PRIMARY KEY,
  `curriculum_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `subtitle` VARCHAR(255) NOT NULL DEFAULT '',
  `description` TEXT NULL,
  `display_order` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_modules_curriculum_order` (`curriculum_id`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `curriculum_lessons` (
  `id` VARCHAR(64) PRIMARY KEY,
  `module_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `duration` VARCHAR(64) NOT NULL DEFAULT '',
  `notes_file` VARCHAR(255) NOT NULL DEFAULT '',
  `display_order` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_lessons_module_order` (`module_id`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `assignments` (
  `id` VARCHAR(64) PRIMARY KEY,
  `course_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `module_title` VARCHAR(255) NOT NULL DEFAULT '',
  `instructions` TEXT NULL,
  `due_date` DATE NULL,
  `max_score` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `portal_notices` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `category` VARCHAR(64) NOT NULL DEFAULT 'General',
  `content` TEXT NOT NULL,
  `is_urgent` TINYINT(1) NOT NULL DEFAULT 0,
  `published_by` VARCHAR(128) NOT NULL DEFAULT 'Staff',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_notices_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `career_openings` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_name` VARCHAR(255) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `course_codes` VARCHAR(255) NOT NULL DEFAULT '',
  `employment_type` VARCHAR(128) NOT NULL DEFAULT '',
  `location` VARCHAR(255) NOT NULL DEFAULT '',
  `description` TEXT NOT NULL,
  `skills` VARCHAR(500) NOT NULL DEFAULT '',
  `application_url` VARCHAR(500) NULL,
  `application_email` VARCHAR(255) NULL,
  `deadline` DATE NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_openings_status_deadline` (`status`, `deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `company_projects` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_name` VARCHAR(255) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `course_codes` VARCHAR(255) NOT NULL DEFAULT '',
  `project_type` VARCHAR(128) NOT NULL DEFAULT '',
  `location` VARCHAR(255) NOT NULL DEFAULT '',
  `description` TEXT NOT NULL,
  `skills` VARCHAR(500) NOT NULL DEFAULT '',
  `engagement` VARCHAR(255) NOT NULL DEFAULT '',
  `contact_url` VARCHAR(500) NULL,
  `contact_email` VARCHAR(255) NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_projects_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `portal_settings` (
  `setting_key` VARCHAR(128) PRIMARY KEY,
  `setting_value` TEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


INSERT INTO `curricula` (`id`, `code`, `title`, `description`, `level`, `duration_weeks`, `batch_timing`, `instructor_name`, `instructor_title`, `status`)
VALUES ('course-cyber-sec', 'CYB-401', 'Cybersecurity', 'Complete 9-month syllabus: 36 teaching weeks, 5 days/week (Days 1-4: 2-hour lectures, 144 lectures / 288 hours; Day 5: MCQ exam, 36 exam days). Modules: Networking & Security Fundamentals, Red Teaming, Blue Teaming, and Digital Forensics.', 'Beginner to Advanced', 36, 'Days 1-4: 2-hr lectures · Day 5: MCQ Exam', 'Arif', 'Cybersecurity Lead Instructor', 'published')
ON DUPLICATE KEY UPDATE
  `code` = VALUES(`code`), `title` = VALUES(`title`), `description` = VALUES(`description`),
  `level` = VALUES(`level`), `duration_weeks` = VALUES(`duration_weeks`), `batch_timing` = VALUES(`batch_timing`),
  `instructor_name` = VALUES(`instructor_name`), `instructor_title` = VALUES(`instructor_title`), `status` = VALUES(`status`);

INSERT INTO `curriculum_modules` (`id`, `curriculum_id`, `title`, `subtitle`, `description`, `display_order`, `status`) VALUES
('mod-cyber-1', 'course-cyber-sec', 'Module 1: Networking and Security Fundamentals', 'Weeks 1-8 · 32 lecture days · 2 months', 'Orientation, Linux/Windows networking, OSI/TCP-IP, IPv4/Subnetting/VLSM, Cisco IOS CLI, IPv6, VLANs, STP, routing, OSPF, DHCP/DNS, NAT, AAA, ACLs, VPNs, firewalls, IDS/IPS, Wireshark, and Module 1 capstone.', 1, 'published'),
('mod-cyber-2', 'course-cyber-sec', 'Module 2: Red Teaming', 'Weeks 9-19 · 44 lecture days · 2.5 months', 'Ethical hacking, Kali lab, OSINT/recon, Nmap & vulnerability scanning, MITM/Layer 2/DoS/Wi-Fi attacks, password & Metasploit exploitation, privilege escalation, Active Directory, OWASP Top 10, API/CMS security, pentest reporting, and Red Team capstone.', 2, 'published'),
('mod-cyber-3', 'course-cyber-sec', 'Module 3: Blue Teaming', 'Weeks 20-28 · 36 lecture days · 2 months', 'SOC workflow, MITRE ATT&CK/NIST/ISO 27001, Windows/Linux logs, Wazuh & Splunk SIEM, EDR/Sysmon, Zeek/Suricata, threat intelligence & hunting, malware analysis, IR playbooks, CIS/cloud/WAF defense, DPDP Act, and SOC simulations.', 3, 'published'),
('mod-cyber-4', 'course-cyber-sec', 'Module 4: Digital Forensics', 'Weeks 29-36 · 32 lecture days · 2 months', 'Cyber crime, chain of custody & IT Act, Autopsy/FTK Imager, NTFS/FAT/ext4, disk imaging & file carving, Windows/Linux/macOS & Volatility memory forensics, PCAP & web log forensics, Android/iOS/cloud forensics, financial/UPI & ransomware investigation, court testimony, and capstone.', 4, 'published')
ON DUPLICATE KEY UPDATE
  `curriculum_id` = VALUES(`curriculum_id`), `title` = VALUES(`title`), `subtitle` = VALUES(`subtitle`),
  `description` = VALUES(`description`), `display_order` = VALUES(`display_order`), `status` = VALUES(`status`);

-- Module 1: Networking and Security Fundamentals
INSERT INTO `curriculum_lessons` (`id`, `module_id`, `title`, `duration`, `notes_file`, `display_order`, `status`) VALUES
('lesson-cyber-w01-d1', 'mod-cyber-1', 'Week 1 · Day 1: Orientation, Internet Basics and Windows Tools', '2 hours', '', 1, 'published'),
('lesson-cyber-w01-d2', 'mod-cyber-1', 'Week 1 · Day 2: Linux Essentials for Networking', '2 hours', '', 2, 'published'),
('lesson-cyber-w01-d3', 'mod-cyber-1', 'Week 1 · Day 3: Network Devices, OSI and TCP/IP Models', '2 hours', '', 3, 'published'),
('lesson-cyber-w01-d4', 'mod-cyber-1', 'Week 1 · Day 4: Cabling, Ethernet and Switch Operation', '2 hours', '', 4, 'published'),
('lesson-cyber-w01-d5', 'mod-cyber-1', 'Week 1 · Day 5: MCQ Exam', 'MCQ Exam', '', 5, 'published'),
('lesson-cyber-w02-d1', 'mod-cyber-1', 'Week 2 · Day 1: IPv4 Addressing and Binary', '2 hours', '', 6, 'published'),
('lesson-cyber-w02-d2', 'mod-cyber-1', 'Week 2 · Day 2: Subnetting 1', '2 hours', '', 7, 'published'),
('lesson-cyber-w02-d3', 'mod-cyber-1', 'Week 2 · Day 3: Subnetting 2 and VLSM', '2 hours', '', 8, 'published'),
('lesson-cyber-w02-d4', 'mod-cyber-1', 'Week 2 · Day 4: Transport and Application Protocols', '2 hours', '', 9, 'published'),
('lesson-cyber-w02-d5', 'mod-cyber-1', 'Week 2 · Day 5: MCQ Exam', 'MCQ Exam', '', 10, 'published'),
('lesson-cyber-w03-d1', 'mod-cyber-1', 'Week 3 · Day 1: Cisco IOS CLI', '2 hours', '', 11, 'published'),
('lesson-cyber-w03-d2', 'mod-cyber-1', 'Week 3 · Day 2: IPv6', '2 hours', '', 12, 'published'),
('lesson-cyber-w03-d3', 'mod-cyber-1', 'Week 3 · Day 3: VLANs and Trunking', '2 hours', '', 13, 'published'),
('lesson-cyber-w03-d4', 'mod-cyber-1', 'Week 3 · Day 4: Inter-VLAN Routing and Layer 2 Troubleshooting', '2 hours', '', 14, 'published'),
('lesson-cyber-w03-d5', 'mod-cyber-1', 'Week 3 · Day 5: MCQ Exam', 'MCQ Exam', '', 15, 'published'),
('lesson-cyber-w04-d1', 'mod-cyber-1', 'Week 4 · Day 1: Spanning Tree Protocol', '2 hours', '', 16, 'published'),
('lesson-cyber-w04-d2', 'mod-cyber-1', 'Week 4 · Day 2: EtherChannel and Layer 2 Security', '2 hours', '', 17, 'published'),
('lesson-cyber-w04-d3', 'mod-cyber-1', 'Week 4 · Day 3: Routing Concepts and Static Routing', '2 hours', '', 18, 'published'),
('lesson-cyber-w04-d4', 'mod-cyber-1', 'Week 4 · Day 4: Mid-Module Practical Test and OSPF Basics', '2 hours', '', 19, 'published'),
('lesson-cyber-w04-d5', 'mod-cyber-1', 'Week 4 · Day 5: MCQ Exam', 'MCQ Exam', '', 20, 'published'),
('lesson-cyber-w05-d1', 'mod-cyber-1', 'Week 5 · Day 1: OSPF in Practice and HSRP', '2 hours', '', 21, 'published'),
('lesson-cyber-w05-d2', 'mod-cyber-1', 'Week 5 · Day 2: DHCP and DNS', '2 hours', '', 22, 'published'),
('lesson-cyber-w05-d3', 'mod-cyber-1', 'Week 5 · Day 3: NAT and Device Management', '2 hours', '', 23, 'published'),
('lesson-cyber-w05-d4', 'mod-cyber-1', 'Week 5 · Day 4: Security Concepts, Hardening and AAA', '2 hours', '', 24, 'published'),
('lesson-cyber-w05-d5', 'mod-cyber-1', 'Week 5 · Day 5: MCQ Exam', 'MCQ Exam', '', 25, 'published'),
('lesson-cyber-w06-d1', 'mod-cyber-1', 'Week 6 · Day 1: Access Control Lists', '2 hours', '', 26, 'published'),
('lesson-cyber-w06-d2', 'mod-cyber-1', 'Week 6 · Day 2: Cryptography and VPNs', '2 hours', '', 27, 'published'),
('lesson-cyber-w06-d3', 'mod-cyber-1', 'Week 6 · Day 3: Wireless and Secure Access', '2 hours', '', 28, 'published'),
('lesson-cyber-w06-d4', 'mod-cyber-1', 'Week 6 · Day 4: Firewalls and DMZ', '2 hours', '', 29, 'published'),
('lesson-cyber-w06-d5', 'mod-cyber-1', 'Week 6 · Day 5: MCQ Exam', 'MCQ Exam', '', 30, 'published'),
('lesson-cyber-w07-d1', 'mod-cyber-1', 'Week 7 · Day 1: IDS/IPS and Scanning', '2 hours', '', 31, 'published'),
('lesson-cyber-w07-d2', 'mod-cyber-1', 'Week 7 · Day 2: Wireshark for Security and Network Attacks', '2 hours', '', 32, 'published'),
('lesson-cyber-w07-d3', 'mod-cyber-1', 'Week 7 · Day 3: Troubleshooting Method and Layer 1-2 Lab', '2 hours', '', 33, 'published'),
('lesson-cyber-w07-d4', 'mod-cyber-1', 'Week 7 · Day 4: Troubleshooting Layer 3 to 7 Lab', '2 hours', '', 34, 'published'),
('lesson-cyber-w07-d5', 'mod-cyber-1', 'Week 7 · Day 5: MCQ Exam', 'MCQ Exam', '', 35, 'published'),
('lesson-cyber-w08-d1', 'mod-cyber-1', 'Week 8 · Day 1: Enterprise Design, WAN, Cloud and Automation Overview', '2 hours', '', 36, 'published'),
('lesson-cyber-w08-d2', 'mod-cyber-1', 'Week 8 · Day 2: Capstone Build', '2 hours', '', 37, 'published'),
('lesson-cyber-w08-d3', 'mod-cyber-1', 'Week 8 · Day 3: Final Practical Exam and Capstone Finishing', '2 hours', '', 38, 'published'),
('lesson-cyber-w08-d4', 'mod-cyber-1', 'Week 8 · Day 4: Capstone Demos and Placement Preparation', '2 hours', '', 39, 'published'),
('lesson-cyber-w08-d5', 'mod-cyber-1', 'Week 8 · Day 5: Final MCQ Exam (Module 1)', 'MCQ Exam', '', 40, 'published')
ON DUPLICATE KEY UPDATE
  `module_id` = VALUES(`module_id`), `title` = VALUES(`title`), `duration` = VALUES(`duration`),
  `notes_file` = VALUES(`notes_file`), `display_order` = VALUES(`display_order`), `status` = VALUES(`status`);

-- Module 2: Red Teaming
INSERT INTO `curriculum_lessons` (`id`, `module_id`, `title`, `duration`, `notes_file`, `display_order`, `status`) VALUES
('lesson-cyber-w09-d1', 'mod-cyber-2', 'Week 9 · Day 1: Ethical Hacking, Laws and Rules of Engagement', '2 hours', '', 1, 'published'),
('lesson-cyber-w09-d2', 'mod-cyber-2', 'Week 9 · Day 2: Pentest Phases and Kali Lab Setup', '2 hours', '', 2, 'published'),
('lesson-cyber-w09-d3', 'mod-cyber-2', 'Week 9 · Day 3: Passive Recon and OSINT', '2 hours', '', 3, 'published'),
('lesson-cyber-w09-d4', 'mod-cyber-2', 'Week 9 · Day 4: Active Recon and DNS Enumeration', '2 hours', '', 4, 'published'),
('lesson-cyber-w09-d5', 'mod-cyber-2', 'Week 9 · Day 5: MCQ Exam', 'MCQ Exam', '', 5, 'published'),
('lesson-cyber-w10-d1', 'mod-cyber-2', 'Week 10 · Day 1: Advanced Network Scanning with Nmap', '2 hours', '', 6, 'published'),
('lesson-cyber-w10-d2', 'mod-cyber-2', 'Week 10 · Day 2: Service and Version Enumeration', '2 hours', '', 7, 'published'),
('lesson-cyber-w10-d3', 'mod-cyber-2', 'Week 10 · Day 3: Vulnerability Assessment with Nessus and OpenVAS', '2 hours', '', 8, 'published'),
('lesson-cyber-w10-d4', 'mod-cyber-2', 'Week 10 · Day 4: SMB, FTP, SSH and SNMP Enumeration', '2 hours', '', 9, 'published'),
('lesson-cyber-w10-d5', 'mod-cyber-2', 'Week 10 · Day 5: MCQ Exam', 'MCQ Exam', '', 10, 'published'),
('lesson-cyber-w11-d1', 'mod-cyber-2', 'Week 11 · Day 1: Sniffing and Packet Capture Attacks', '2 hours', '', 11, 'published'),
('lesson-cyber-w11-d2', 'mod-cyber-2', 'Week 11 · Day 2: ARP Spoofing and Man-in-the-Middle', '2 hours', '', 12, 'published'),
('lesson-cyber-w11-d3', 'mod-cyber-2', 'Week 11 · Day 3: DNS Spoofing and DHCP Attacks', '2 hours', '', 13, 'published'),
('lesson-cyber-w11-d4', 'mod-cyber-2', 'Week 11 · Day 4: Attacking Network Services (SMB, FTP, Telnet, RDP)', '2 hours', '', 14, 'published'),
('lesson-cyber-w11-d5', 'mod-cyber-2', 'Week 11 · Day 5: MCQ Exam', 'MCQ Exam', '', 15, 'published'),
('lesson-cyber-w12-d1', 'mod-cyber-2', 'Week 12 · Day 1: Layer 2 Attacks (VLAN Hopping, STP, CAM Flooding)', '2 hours', '', 16, 'published'),
('lesson-cyber-w12-d2', 'mod-cyber-2', 'Week 12 · Day 2: Denial of Service Attacks and Defences', '2 hours', '', 17, 'published'),
('lesson-cyber-w12-d3', 'mod-cyber-2', 'Week 12 · Day 3: Firewall and IDS Evasion Basics', '2 hours', '', 18, 'published'),
('lesson-cyber-w12-d4', 'mod-cyber-2', 'Week 12 · Day 4: Pivoting and Tunnelling', '2 hours', '', 19, 'published'),
('lesson-cyber-w12-d5', 'mod-cyber-2', 'Week 12 · Day 5: MCQ Exam', 'MCQ Exam', '', 20, 'published'),
('lesson-cyber-w13-d1', 'mod-cyber-2', 'Week 13 · Day 1: Wi-Fi Fundamentals and Monitor Mode', '2 hours', '', 21, 'published'),
('lesson-cyber-w13-d2', 'mod-cyber-2', 'Week 13 · Day 2: WPA2 Handshake Capture and Cracking', '2 hours', '', 22, 'published'),
('lesson-cyber-w13-d3', 'mod-cyber-2', 'Week 13 · Day 3: WPS, Evil Twin and Rogue AP Attacks', '2 hours', '', 23, 'published'),
('lesson-cyber-w13-d4', 'mod-cyber-2', 'Week 13 · Day 4: WPA3 and Enterprise Wi-Fi Attacks', '2 hours', '', 24, 'published'),
('lesson-cyber-w13-d5', 'mod-cyber-2', 'Week 13 · Day 5: MCQ Exam', 'MCQ Exam', '', 25, 'published'),
('lesson-cyber-w14-d1', 'mod-cyber-2', 'Week 14 · Day 1: Password Attacks and Hash Cracking', '2 hours', '', 26, 'published'),
('lesson-cyber-w14-d2', 'mod-cyber-2', 'Week 14 · Day 2: Exploitation Basics and Metasploit', '2 hours', '', 27, 'published'),
('lesson-cyber-w14-d3', 'mod-cyber-2', 'Week 14 · Day 3: Payloads, Shells and Reverse Shells', '2 hours', '', 28, 'published'),
('lesson-cyber-w14-d4', 'mod-cyber-2', 'Week 14 · Day 4: Buffer Overflow Basics', '2 hours', '', 29, 'published'),
('lesson-cyber-w14-d5', 'mod-cyber-2', 'Week 14 · Day 5: MCQ Exam', 'MCQ Exam', '', 30, 'published'),
('lesson-cyber-w15-d1', 'mod-cyber-2', 'Week 15 · Day 1: Windows Privilege Escalation', '2 hours', '', 31, 'published'),
('lesson-cyber-w15-d2', 'mod-cyber-2', 'Week 15 · Day 2: Linux Privilege Escalation', '2 hours', '', 32, 'published'),
('lesson-cyber-w15-d3', 'mod-cyber-2', 'Week 15 · Day 3: Post-Exploitation and Persistence', '2 hours', '', 33, 'published'),
('lesson-cyber-w15-d4', 'mod-cyber-2', 'Week 15 · Day 4: Credential Dumping and Lateral Movement', '2 hours', '', 34, 'published'),
('lesson-cyber-w15-d5', 'mod-cyber-2', 'Week 15 · Day 5: MCQ Exam', 'MCQ Exam', '', 35, 'published'),
('lesson-cyber-w16-d1', 'mod-cyber-2', 'Week 16 · Day 1: Active Directory Basics and Enumeration', '2 hours', '', 36, 'published'),
('lesson-cyber-w16-d2', 'mod-cyber-2', 'Week 16 · Day 2: Kerberos Attacks (Kerberoasting, AS-REP Roasting)', '2 hours', '', 37, 'published'),
('lesson-cyber-w16-d3', 'mod-cyber-2', 'Week 16 · Day 3: NTLM Relay and Pass-the-Hash', '2 hours', '', 38, 'published'),
('lesson-cyber-w16-d4', 'mod-cyber-2', 'Week 16 · Day 4: Domain Takeover Concepts and AD Defences', '2 hours', '', 39, 'published'),
('lesson-cyber-w16-d5', 'mod-cyber-2', 'Week 16 · Day 5: MCQ Exam', 'MCQ Exam', '', 40, 'published'),
('lesson-cyber-w17-d1', 'mod-cyber-2', 'Week 17 · Day 1: HTTP, Web Architecture and Burp Suite', '2 hours', '', 41, 'published'),
('lesson-cyber-w17-d2', 'mod-cyber-2', 'Week 17 · Day 2: OWASP Top 10 Overview', '2 hours', '', 42, 'published'),
('lesson-cyber-w17-d3', 'mod-cyber-2', 'Week 17 · Day 3: SQL Injection', '2 hours', '', 43, 'published'),
('lesson-cyber-w17-d4', 'mod-cyber-2', 'Week 17 · Day 4: Cross-Site Scripting (XSS)', '2 hours', '', 44, 'published'),
('lesson-cyber-w17-d5', 'mod-cyber-2', 'Week 17 · Day 5: MCQ Exam', 'MCQ Exam', '', 45, 'published'),
('lesson-cyber-w18-d1', 'mod-cyber-2', 'Week 18 · Day 1: Authentication and Session Attacks', '2 hours', '', 46, 'published'),
('lesson-cyber-w18-d2', 'mod-cyber-2', 'Week 18 · Day 2: Access Control Flaws, IDOR and CSRF', '2 hours', '', 47, 'published'),
('lesson-cyber-w18-d3', 'mod-cyber-2', 'Week 18 · Day 3: File Upload, LFI/RFI and Command Injection', '2 hours', '', 48, 'published'),
('lesson-cyber-w18-d4', 'mod-cyber-2', 'Week 18 · Day 4: API Security Testing and Bug Bounty Basics', '2 hours', '', 49, 'published'),
('lesson-cyber-w18-d5', 'mod-cyber-2', 'Week 18 · Day 5: MCQ Exam', 'MCQ Exam', '', 50, 'published'),
('lesson-cyber-w19-d1', 'mod-cyber-2', 'Week 19 · Day 1: WordPress and CMS Security Testing', '2 hours', '', 51, 'published'),
('lesson-cyber-w19-d2', 'mod-cyber-2', 'Week 19 · Day 2: Social Engineering and Phishing Awareness', '2 hours', '', 52, 'published'),
('lesson-cyber-w19-d3', 'mod-cyber-2', 'Week 19 · Day 3: Writing Professional Pentest Reports', '2 hours', '', 53, 'published'),
('lesson-cyber-w19-d4', 'mod-cyber-2', 'Week 19 · Day 4: Red Team Capstone and Presentation', '2 hours', '', 54, 'published'),
('lesson-cyber-w19-d5', 'mod-cyber-2', 'Week 19 · Day 5: Final MCQ Exam (Module 2)', 'MCQ Exam', '', 55, 'published')
ON DUPLICATE KEY UPDATE
  `module_id` = VALUES(`module_id`), `title` = VALUES(`title`), `duration` = VALUES(`duration`),
  `notes_file` = VALUES(`notes_file`), `display_order` = VALUES(`display_order`), `status` = VALUES(`status`);

-- Module 3: Blue Teaming
INSERT INTO `curriculum_lessons` (`id`, `module_id`, `title`, `duration`, `notes_file`, `display_order`, `status`) VALUES
('lesson-cyber-w20-d1', 'mod-cyber-3', 'Week 20 · Day 1: SOC Roles, Tiers and Workflow', '2 hours', '', 1, 'published'),
('lesson-cyber-w20-d2', 'mod-cyber-3', 'Week 20 · Day 2: Security Frameworks (MITRE ATT&CK, NIST, ISO 27001)', '2 hours', '', 2, 'published'),
('lesson-cyber-w20-d3', 'mod-cyber-3', 'Week 20 · Day 3: Cyber Kill Chain and Threat Landscape', '2 hours', '', 3, 'published'),
('lesson-cyber-w20-d4', 'mod-cyber-3', 'Week 20 · Day 4: Log Basics and Log Sources', '2 hours', '', 4, 'published'),
('lesson-cyber-w20-d5', 'mod-cyber-3', 'Week 20 · Day 5: MCQ Exam', 'MCQ Exam', '', 5, 'published'),
('lesson-cyber-w21-d1', 'mod-cyber-3', 'Week 21 · Day 1: Windows Event Logs', '2 hours', '', 6, 'published'),
('lesson-cyber-w21-d2', 'mod-cyber-3', 'Week 21 · Day 2: Linux and Network Device Logs', '2 hours', '', 7, 'published'),
('lesson-cyber-w21-d3', 'mod-cyber-3', 'Week 21 · Day 3: SIEM Introduction and Architecture', '2 hours', '', 8, 'published'),
('lesson-cyber-w21-d4', 'mod-cyber-3', 'Week 21 · Day 4: Wazuh Installation and Agents', '2 hours', '', 9, 'published'),
('lesson-cyber-w21-d5', 'mod-cyber-3', 'Week 21 · Day 5: MCQ Exam', 'MCQ Exam', '', 10, 'published'),
('lesson-cyber-w22-d1', 'mod-cyber-3', 'Week 22 · Day 1: Splunk Basics and Search Language', '2 hours', '', 11, 'published'),
('lesson-cyber-w22-d2', 'mod-cyber-3', 'Week 22 · Day 2: Building Dashboards and Alerts', '2 hours', '', 12, 'published'),
('lesson-cyber-w22-d3', 'mod-cyber-3', 'Week 22 · Day 3: Writing Detection Rules', '2 hours', '', 13, 'published'),
('lesson-cyber-w22-d4', 'mod-cyber-3', 'Week 22 · Day 4: Alert Triage and False Positives', '2 hours', '', 14, 'published'),
('lesson-cyber-w22-d5', 'mod-cyber-3', 'Week 22 · Day 5: MCQ Exam', 'MCQ Exam', '', 15, 'published'),
('lesson-cyber-w23-d1', 'mod-cyber-3', 'Week 23 · Day 1: Endpoint Security and EDR Basics', '2 hours', '', 16, 'published'),
('lesson-cyber-w23-d2', 'mod-cyber-3', 'Week 23 · Day 2: Sysmon and Windows Hardening', '2 hours', '', 17, 'published'),
('lesson-cyber-w23-d3', 'mod-cyber-3', 'Week 23 · Day 3: Network Monitoring with Zeek and Suricata', '2 hours', '', 18, 'published'),
('lesson-cyber-w23-d4', 'mod-cyber-3', 'Week 23 · Day 4: Firewall Log Analysis and Threat Blocking', '2 hours', '', 19, 'published'),
('lesson-cyber-w23-d5', 'mod-cyber-3', 'Week 23 · Day 5: MCQ Exam', 'MCQ Exam', '', 20, 'published'),
('lesson-cyber-w24-d1', 'mod-cyber-3', 'Week 24 · Day 1: Threat Intelligence Basics and Feeds', '2 hours', '', 21, 'published'),
('lesson-cyber-w24-d2', 'mod-cyber-3', 'Week 24 · Day 2: Indicators of Compromise (IOCs)', '2 hours', '', 22, 'published'),
('lesson-cyber-w24-d3', 'mod-cyber-3', 'Week 24 · Day 3: Threat Hunting Methods', '2 hours', '', 23, 'published'),
('lesson-cyber-w24-d4', 'mod-cyber-3', 'Week 24 · Day 4: Hunting with MITRE ATT&CK', '2 hours', '', 24, 'published'),
('lesson-cyber-w24-d5', 'mod-cyber-3', 'Week 24 · Day 5: MCQ Exam', 'MCQ Exam', '', 25, 'published'),
('lesson-cyber-w25-d1', 'mod-cyber-3', 'Week 25 · Day 1: Malware Types and Behaviour', '2 hours', '', 26, 'published'),
('lesson-cyber-w25-d2', 'mod-cyber-3', 'Week 25 · Day 2: Static Malware Analysis Basics', '2 hours', '', 27, 'published'),
('lesson-cyber-w25-d3', 'mod-cyber-3', 'Week 25 · Day 3: Dynamic Malware Analysis in a Sandbox', '2 hours', '', 28, 'published'),
('lesson-cyber-w25-d4', 'mod-cyber-3', 'Week 25 · Day 4: Phishing and Email Header Analysis', '2 hours', '', 29, 'published'),
('lesson-cyber-w25-d5', 'mod-cyber-3', 'Week 25 · Day 5: MCQ Exam', 'MCQ Exam', '', 30, 'published'),
('lesson-cyber-w26-d1', 'mod-cyber-3', 'Week 26 · Day 1: Incident Response Lifecycle', '2 hours', '', 31, 'published'),
('lesson-cyber-w26-d2', 'mod-cyber-3', 'Week 26 · Day 2: IR Playbooks and Runbooks', '2 hours', '', 32, 'published'),
('lesson-cyber-w26-d3', 'mod-cyber-3', 'Week 26 · Day 3: Containment, Eradication and Recovery', '2 hours', '', 33, 'published'),
('lesson-cyber-w26-d4', 'mod-cyber-3', 'Week 26 · Day 4: Case Study: Ransomware Incident', '2 hours', '', 34, 'published'),
('lesson-cyber-w26-d5', 'mod-cyber-3', 'Week 26 · Day 5: MCQ Exam', 'MCQ Exam', '', 35, 'published'),
('lesson-cyber-w27-d1', 'mod-cyber-3', 'Week 27 · Day 1: Vulnerability Management Process', '2 hours', '', 36, 'published'),
('lesson-cyber-w27-d2', 'mod-cyber-3', 'Week 27 · Day 2: Patch Management and Hardening Baselines (CIS)', '2 hours', '', 37, 'published'),
('lesson-cyber-w27-d3', 'mod-cyber-3', 'Week 27 · Day 3: Cloud Security Basics (AWS and Azure Logs)', '2 hours', '', 38, 'published'),
('lesson-cyber-w27-d4', 'mod-cyber-3', 'Week 27 · Day 4: Web Application Firewall and Defending Web Apps', '2 hours', '', 39, 'published'),
('lesson-cyber-w27-d5', 'mod-cyber-3', 'Week 27 · Day 5: MCQ Exam', 'MCQ Exam', '', 40, 'published'),
('lesson-cyber-w28-d1', 'mod-cyber-3', 'Week 28 · Day 1: Security Policies, Risk and Compliance (ISO 27001, DPDP Act)', '2 hours', '', 41, 'published'),
('lesson-cyber-w28-d2', 'mod-cyber-3', 'Week 28 · Day 2: SOC Simulation 1: Detect', '2 hours', '', 42, 'published'),
('lesson-cyber-w28-d3', 'mod-cyber-3', 'Week 28 · Day 3: SOC Simulation 2: Respond and Report', '2 hours', '', 43, 'published'),
('lesson-cyber-w28-d4', 'mod-cyber-3', 'Week 28 · Day 4: Blue Team Capstone and Presentation', '2 hours', '', 44, 'published'),
('lesson-cyber-w28-d5', 'mod-cyber-3', 'Week 28 · Day 5: Final MCQ Exam (Module 3)', 'MCQ Exam', '', 45, 'published')
ON DUPLICATE KEY UPDATE
  `module_id` = VALUES(`module_id`), `title` = VALUES(`title`), `duration` = VALUES(`duration`),
  `notes_file` = VALUES(`notes_file`), `display_order` = VALUES(`display_order`), `status` = VALUES(`status`);

-- Module 4: Digital Forensics
INSERT INTO `curriculum_lessons` (`id`, `module_id`, `title`, `duration`, `notes_file`, `display_order`, `status`) VALUES
('lesson-cyber-w29-d1', 'mod-cyber-4', 'Week 29 · Day 1: Introduction to Digital Forensics and Cyber Crime', '2 hours', '', 1, 'published'),
('lesson-cyber-w29-d2', 'mod-cyber-4', 'Week 29 · Day 2: Forensic Process, Evidence Handling and Chain of Custody', '2 hours', '', 2, 'published'),
('lesson-cyber-w29-d3', 'mod-cyber-4', 'Week 29 · Day 3: Cyber Laws, IT Act and Admissible Evidence', '2 hours', '', 3, 'published'),
('lesson-cyber-w29-d4', 'mod-cyber-4', 'Week 29 · Day 4: Forensic Lab Setup and Tools (Autopsy, FTK Imager)', '2 hours', '', 4, 'published'),
('lesson-cyber-w29-d5', 'mod-cyber-4', 'Week 29 · Day 5: MCQ Exam', 'MCQ Exam', '', 5, 'published'),
('lesson-cyber-w30-d1', 'mod-cyber-4', 'Week 30 · Day 1: Storage Devices and File Systems (NTFS, FAT, ext4)', '2 hours', '', 6, 'published'),
('lesson-cyber-w30-d2', 'mod-cyber-4', 'Week 30 · Day 2: Disk Imaging and Write Blockers', '2 hours', '', 7, 'published'),
('lesson-cyber-w30-d3', 'mod-cyber-4', 'Week 30 · Day 3: Hashing and Evidence Integrity', '2 hours', '', 8, 'published'),
('lesson-cyber-w30-d4', 'mod-cyber-4', 'Week 30 · Day 4: Data Recovery and File Carving', '2 hours', '', 9, 'published'),
('lesson-cyber-w30-d5', 'mod-cyber-4', 'Week 30 · Day 5: MCQ Exam', 'MCQ Exam', '', 10, 'published'),
('lesson-cyber-w31-d1', 'mod-cyber-4', 'Week 31 · Day 1: Windows Registry Forensics', '2 hours', '', 11, 'published'),
('lesson-cyber-w31-d2', 'mod-cyber-4', 'Week 31 · Day 2: User Activity, Prefetch and Jump Lists', '2 hours', '', 12, 'published'),
('lesson-cyber-w31-d3', 'mod-cyber-4', 'Week 31 · Day 3: Windows Event Logs and Timeline Analysis', '2 hours', '', 13, 'published'),
('lesson-cyber-w31-d4', 'mod-cyber-4', 'Week 31 · Day 4: Browser and Email Forensics', '2 hours', '', 14, 'published'),
('lesson-cyber-w31-d5', 'mod-cyber-4', 'Week 31 · Day 5: MCQ Exam', 'MCQ Exam', '', 15, 'published'),
('lesson-cyber-w32-d1', 'mod-cyber-4', 'Week 32 · Day 1: Linux and macOS Forensics', '2 hours', '', 16, 'published'),
('lesson-cyber-w32-d2', 'mod-cyber-4', 'Week 32 · Day 2: Memory Forensics Basics', '2 hours', '', 17, 'published'),
('lesson-cyber-w32-d3', 'mod-cyber-4', 'Week 32 · Day 3: Memory Analysis with Volatility', '2 hours', '', 18, 'published'),
('lesson-cyber-w32-d4', 'mod-cyber-4', 'Week 32 · Day 4: Malware Artifacts in Memory', '2 hours', '', 19, 'published'),
('lesson-cyber-w32-d5', 'mod-cyber-4', 'Week 32 · Day 5: MCQ Exam', 'MCQ Exam', '', 20, 'published'),
('lesson-cyber-w33-d1', 'mod-cyber-4', 'Week 33 · Day 1: Network Traffic Capture and Analysis', '2 hours', '', 21, 'published'),
('lesson-cyber-w33-d2', 'mod-cyber-4', 'Week 33 · Day 2: Analysing PCAPs with Wireshark and NetworkMiner', '2 hours', '', 22, 'published'),
('lesson-cyber-w33-d3', 'mod-cyber-4', 'Week 33 · Day 3: Web Server and Log Forensics', '2 hours', '', 23, 'published'),
('lesson-cyber-w33-d4', 'mod-cyber-4', 'Week 33 · Day 4: Investigating Intrusions with Logs', '2 hours', '', 24, 'published'),
('lesson-cyber-w33-d5', 'mod-cyber-4', 'Week 33 · Day 5: MCQ Exam', 'MCQ Exam', '', 25, 'published'),
('lesson-cyber-w34-d1', 'mod-cyber-4', 'Week 34 · Day 1: Android Forensics', '2 hours', '', 26, 'published'),
('lesson-cyber-w34-d2', 'mod-cyber-4', 'Week 34 · Day 2: iOS Forensics Basics', '2 hours', '', 27, 'published'),
('lesson-cyber-w34-d3', 'mod-cyber-4', 'Week 34 · Day 3: App Data and Messaging Analysis', '2 hours', '', 28, 'published'),
('lesson-cyber-w34-d4', 'mod-cyber-4', 'Week 34 · Day 4: Cloud and Social Media Forensics', '2 hours', '', 29, 'published'),
('lesson-cyber-w34-d5', 'mod-cyber-4', 'Week 34 · Day 5: MCQ Exam', 'MCQ Exam', '', 30, 'published'),
('lesson-cyber-w35-d1', 'mod-cyber-4', 'Week 35 · Day 1: Anti-Forensics and Steganography', '2 hours', '', 31, 'published'),
('lesson-cyber-w35-d2', 'mod-cyber-4', 'Week 35 · Day 2: Investigating Financial Fraud, UPI and Online Scams', '2 hours', '', 32, 'published'),
('lesson-cyber-w35-d3', 'mod-cyber-4', 'Week 35 · Day 3: Ransomware and Malware Investigation', '2 hours', '', 33, 'published'),
('lesson-cyber-w35-d4', 'mod-cyber-4', 'Week 35 · Day 4: Dark Web and Cryptocurrency Basics', '2 hours', '', 34, 'published'),
('lesson-cyber-w35-d5', 'mod-cyber-4', 'Week 35 · Day 5: MCQ Exam', 'MCQ Exam', '', 35, 'published'),
('lesson-cyber-w36-d1', 'mod-cyber-4', 'Week 36 · Day 1: Forensic Report Writing', '2 hours', '', 36, 'published'),
('lesson-cyber-w36-d2', 'mod-cyber-4', 'Week 36 · Day 2: Expert Testimony and Court Procedure', '2 hours', '', 37, 'published'),
('lesson-cyber-w36-d3', 'mod-cyber-4', 'Week 36 · Day 3: Forensic Capstone Investigation', '2 hours', '', 38, 'published'),
('lesson-cyber-w36-d4', 'mod-cyber-4', 'Week 36 · Day 4: Final Review and Placement Preparation', '2 hours', '', 39, 'published'),
('lesson-cyber-w36-d5', 'mod-cyber-4', 'Week 36 · Day 5: Final MCQ Exam (Full Course)', 'MCQ Exam', '', 40, 'published')
ON DUPLICATE KEY UPDATE
  `module_id` = VALUES(`module_id`), `title` = VALUES(`title`), `duration` = VALUES(`duration`),
  `notes_file` = VALUES(`notes_file`), `display_order` = VALUES(`display_order`), `status` = VALUES(`status`);

INSERT INTO `assignments` (`id`, `course_id`, `title`, `module_title`, `instructions`, `due_date`, `max_score`, `status`) VALUES
('assign-cyber-mod1-final', 'course-cyber-sec', 'Module 1 Final MCQ Exam & Capstone Demo', 'Module 1: Networking and Security Fundamentals (Weeks 1-8)', 'Complete the Week 8 Capstone Build, final practical exam, and Module 1 Final MCQ Exam.', '2027-02-02', 100, 'published'),
('assign-cyber-mod2-final', 'course-cyber-sec', 'Module 2 Final MCQ Exam & Red Team Pentest Report', 'Module 2: Red Teaming (Weeks 9-19)', 'Submit the professional pentest report, Red Team Capstone presentation, and complete the Module 2 Final MCQ Exam.', '2027-04-20', 100, 'published'),
('assign-cyber-mod3-final', 'course-cyber-sec', 'Module 3 Final MCQ Exam & SOC Simulation Report', 'Module 3: Blue Teaming (Weeks 20-28)', 'Complete SOC Simulation 1 (Detect) & 2 (Respond and Report), Blue Team Capstone, and Module 3 Final MCQ Exam.', '2027-06-22', 100, 'published'),
('assign-cyber-mod4-final', 'course-cyber-sec', 'Full Course Final MCQ Exam & Forensic Capstone Investigation', 'Module 4: Digital Forensics (Weeks 29-36)', 'Deliver the Forensic Capstone Investigation, forensic report, and complete the Full Course Final MCQ Exam.', '2027-08-17', 100, 'published')
ON DUPLICATE KEY UPDATE
  `course_id` = VALUES(`course_id`), `title` = VALUES(`title`), `module_title` = VALUES(`module_title`),
  `instructions` = VALUES(`instructions`), `due_date` = VALUES(`due_date`), `max_score` = VALUES(`max_score`), `status` = VALUES(`status`);
