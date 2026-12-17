<?php
require __DIR__ . '/lib.php'; require_login();
// Change a status here as modules are built: Built, Partly or Not built.
$built = ['Attendance Management', 'Student Leave', 'Face Recognition Attendance'];
$partly = ['Student Management', 'Parent Portal', 'Biometric Attendance', 'Reporting', 'Dashboards', 'Mobile Application'];
$groups = [
  'Student Success' => 'Examinations|Course Management|Admissions|Faculty Management|Financial Management|Student Management',
  'Daily Operations' => 'Classrooms and Facilities|Gradebook|Online Applications|Staff Timesheets|Timetables|Fee Payment|Attendance Management|Assignments|Student Leave',
  'Teaching and Learning' => 'Learning Management|Quizzes and Assessment',
  'Strategic' => 'Digital Library|KPI Dashboard|Dashboards|Reporting|OMR Scanning|Exam Anti-Cheating|No-Code Studio|E-Signature|Documents|Events|Thesis Management|Mobile Application|School Accounting|Biometric Attendance|Library|Approval Workflows|Convocation|Assignment Annotation|Face Recognition Attendance|Live Classroom|Enrollment Marketing',
  'Finance and Administration' => 'E-Commerce|Accounting|Purchasing|Expenses|CRM|Recruitment|Email Integration|Inventory|Asset Requests|Staff Appraisals|Email Marketing|Payroll|Sales',
  'Campus Operations' => 'Transport|Parent Portal|Campus and Hostel|Placement|Canteen',
  'Engagement' => 'Polls|Helpdesk|Community Forums|Transcripts|Grievances|Course Discussions|News Portal|Blog|Notice Board|Appointments|Surveys',
  'Integrations' => 'Moodle|BigBlueButton|Zoom|WhatsApp|Social Media|Google Meet|Microsoft Teams',
];
page_header('Features', 'features.php'); ?>
<?php foreach ($groups as $title => $names): ?>
<div class="card wide"><h2><?= e($title) ?></h2><table><tbody>
<?php foreach (explode('|', $names) as $n): $s = in_array($n, $built, true) ? 'Built' : (in_array($n, $partly, true) ? 'Partly' : 'Not built'); ?>
  <tr><td><?= e($n) ?></td><td><span class="pill<?= $s === 'Built' ? ' in' : ($s === 'Partly' ? ' out' : '') ?>"><?= $s ?></span></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endforeach; page_footer();
