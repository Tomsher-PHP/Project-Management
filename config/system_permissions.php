<?php

return [

    // DASHBOARD
    ['name' => 'dashboard.view',   'label' => 'Dashboard', 'sort_order' => 500, 'default_checked' => false],

    // USER
    ['name' => 'user.view_all_users', 'label' => 'User', 'sort_order' => 1000, 'default_checked' => false],
    ['name' => 'user.view',           'label' => 'User', 'sort_order' => 1020, 'default_checked' => true],
    ['name' => 'user.create',         'label' => 'User', 'sort_order' => 1040, 'default_checked' => false],
    ['name' => 'user.edit',           'label' => 'User', 'sort_order' => 1060, 'default_checked' => false],
    ['name' => 'user.delete',         'label' => 'User', 'sort_order' => 1080, 'default_checked' => false],
    ['name' => 'user.restore',        'label' => 'User', 'sort_order' => 1100, 'default_checked' => false],
    ['name' => 'user.export',         'label' => 'User', 'sort_order' => 1110, 'default_checked' => false],
    ['name' => 'user.tree_view',      'label' => 'User', 'sort_order' => 1120, 'default_checked' => true],
    ['name' => 'user.leave_details.view',  'label' => 'Leave Details',    'sort_order' => 1130, 'default_checked' => true],
    ['name' => 'user.leave_details.create', 'label' => 'Leave Details', 'sort_order' => 1140, 'default_checked' => true],
    ['name' => 'user.leave_details.edit', 'label' => 'Leave Details', 'sort_order' => 1150, 'default_checked' => true],
    ['name' => 'user_leave_balance.import',  'label' => 'Leave Details', 'sort_order' => 1160, 'default_checked' => true,],

    // TEAM
    ['name' => 'team.view_all_teams', 'label' => 'Team', 'sort_order' => 2000, 'default_checked' => false],
    ['name' => 'team.view',           'label' => 'Team', 'sort_order' => 2020, 'default_checked' => true],
    ['name' => 'team.create',         'label' => 'Team', 'sort_order' => 2040, 'default_checked' => false],
    ['name' => 'team.edit',           'label' => 'Team', 'sort_order' => 2060, 'default_checked' => false],
    ['name' => 'team.delete',         'label' => 'Team', 'sort_order' => 2080, 'default_checked' => false],

    // CUSTOMER
    ['name' => 'customer.view',    'label' => 'Customer', 'sort_order' => 3000, 'default_checked' => false],
    ['name' => 'customer.create',  'label' => 'Customer', 'sort_order' => 3020, 'default_checked' => false],
    ['name' => 'customer.edit',    'label' => 'Customer', 'sort_order' => 3040, 'default_checked' => false],
    ['name' => 'customer.delete',  'label' => 'Customer', 'sort_order' => 3060, 'default_checked' => false],
    ['name' => 'customer.restore', 'label' => 'Customer', 'sort_order' => 3080, 'default_checked' => false],

    // PROJECT
    ['name' => 'project.view_all_projects',     'label' => 'Project', 'sort_order' => 4000, 'default_checked' => false],
    ['name' => 'project.view',                  'label' => 'Project', 'sort_order' => 4020, 'default_checked' => true],
    ['name' => 'project.create',                'label' => 'Project', 'sort_order' => 4040, 'default_checked' => false],
    ['name' => 'project.edit',                  'label' => 'Project', 'sort_order' => 4060, 'default_checked' => false],
    ['name' => 'project.delete',                'label' => 'Project', 'sort_order' => 4080, 'default_checked' => false],
    ['name' => 'project.restore',               'label' => 'Project', 'sort_order' => 4100, 'default_checked' => false],
    ['name' => 'project.add_team',              'label' => 'Project', 'sort_order' => 4120, 'default_checked' => false],
    ['name' => 'project.remove_team',           'label' => 'Project', 'sort_order' => 4140, 'default_checked' => false],
    ['name' => 'project.add_scope',             'label' => 'Project', 'sort_order' => 4160, 'default_checked' => false],
    ['name' => 'project.remove_scope',          'label' => 'Project', 'sort_order' => 4180, 'default_checked' => false],
    ['name' => 'project.external_scope',        'label' => 'Project', 'sort_order' => 4185, 'default_checked' => false],
    ['name' => 'project.add_notes_files',       'label' => 'Project', 'sort_order' => 4200, 'default_checked' => false],
    ['name' => 'project.remove_notes_files',    'label' => 'Project', 'sort_order' => 4220, 'default_checked' => false],
    ['name' => 'project.status_change',         'label' => 'Project', 'sort_order' => 4240, 'default_checked' => false],
    ['name' => 'project.customer_end_date',     'label' => 'Project', 'sort_order' => 4260, 'default_checked' => false],
    ['name' => 'project.add_payment_status',    'label' => 'Project', 'sort_order' => 4280, 'default_checked' => false],
    ['name' => 'project.view_payment_status',   'label' => 'Project', 'sort_order' => 4290, 'default_checked' => false],
    ['name' => 'project.export',                'label' => 'Project', 'sort_order' => 4300, 'default_checked' => false],

    // PROJECT MILESTONE
    ['name' => 'project_milestone.view',    'label' => 'Project Milestone', 'sort_order' => 5000, 'default_checked' => true],
    ['name' => 'project_milestone.create',  'label' => 'Project Milestone', 'sort_order' => 5020, 'default_checked' => false],
    ['name' => 'project_milestone.edit',    'label' => 'Project Milestone', 'sort_order' => 5040, 'default_checked' => false],
    ['name' => 'project_milestone.delete',  'label' => 'Project Milestone', 'sort_order' => 5060, 'default_checked' => false],
    ['name' => 'project_milestone.restore', 'label' => 'Project Milestone', 'sort_order' => 5080, 'default_checked' => false],

    // PROJECT SPRINT
    ['name' => 'project_sprint.view',    'label' => 'Project Sprint', 'sort_order' => 6000, 'default_checked' => true],
    ['name' => 'project_sprint.create',  'label' => 'Project Sprint', 'sort_order' => 6020, 'default_checked' => false],
    ['name' => 'project_sprint.edit',    'label' => 'Project Sprint', 'sort_order' => 6040, 'default_checked' => false],
    ['name' => 'project_sprint.delete',  'label' => 'Project Sprint', 'sort_order' => 6060, 'default_checked' => false],
    ['name' => 'project_sprint.restore', 'label' => 'Project Sprint', 'sort_order' => 6080, 'default_checked' => false],

    // PROJECT TRACKING
    ['name' => 'project_tracking.view',    'label' => 'Project Tracking', 'sort_order' => 6200, 'default_checked' => false],
    ['name' => 'project_tracking.create',  'label' => 'Project Tracking', 'sort_order' => 6220, 'default_checked' => false],
    ['name' => 'project_tracking.edit',    'label' => 'Project Tracking', 'sort_order' => 6240, 'default_checked' => false],
    ['name' => 'project_tracking.delete',  'label' => 'Project Tracking', 'sort_order' => 6260, 'default_checked' => false],
    ['name' => 'project_tracking.export',  'label' => 'Project Tracking', 'sort_order' => 6280, 'default_checked' => false],

    // PROJECT HOSTING
    ['name' => 'project_hosting.view',    'label' => 'Project Hosting', 'sort_order' => 6300, 'default_checked' => false],
    ['name' => 'project_hosting.create',  'label' => 'Project Hosting', 'sort_order' => 6320, 'default_checked' => false],
    ['name' => 'project_hosting.edit',    'label' => 'Project Hosting', 'sort_order' => 6340, 'default_checked' => false],
    ['name' => 'project_hosting.delete',  'label' => 'Project Hosting', 'sort_order' => 6360, 'default_checked' => false],

    // PROJECT - SMO MANAGEMENT
    ['name' => 'project_smo.view','label' => 'Project SMO', 'sort_order' => 6370, 'default_checked' => false],
    ['name' => 'project_smo.manage_settings','label' => 'Project SMO', 'sort_order' => 6380, 'default_checked' => false],
    ['name' => 'project_smo.manage_configurations','label' => 'Project SMO', 'sort_order' => 6390, 'default_checked' => false],

    // TASK
    ['name' => 'task.view_all_tasks',     'label' => 'Task', 'sort_order' => 7000, 'default_checked' => false],
    ['name' => 'task.view',               'label' => 'Task', 'sort_order' => 7020, 'default_checked' => true],
    ['name' => 'task.create',             'label' => 'Task', 'sort_order' => 7040, 'default_checked' => false],
    ['name' => 'task.edit',               'label' => 'Task', 'sort_order' => 7060, 'default_checked' => false],
    ['name' => 'task.delete',             'label' => 'Task', 'sort_order' => 7080, 'default_checked' => false],
    ['name' => 'task.add_notes_files',    'label' => 'Task', 'sort_order' => 7120, 'default_checked' => false],
    ['name' => 'task.remove_notes_files', 'label' => 'Task', 'sort_order' => 7140, 'default_checked' => false],
    ['name' => 'task.move',               'label' => 'Task', 'sort_order' => 7160, 'default_checked' => false],
    ['name' => 'task.quick_task',         'label' => 'Task', 'sort_order' => 7165, 'default_checked' => false],

    // Ticket Management
    ['name' => 'ticket.view_all',         'label' => 'Ticket',    'sort_order' => 7200, 'default_checked' => false],
    ['name' => 'ticket.view',             'label' => 'Ticket',    'sort_order' => 7210, 'default_checked' => false],
    ['name' => 'ticket.create',           'label' => 'Ticket',    'sort_order' => 7220, 'default_checked' => false],
    ['name' => 'ticket.edit',             'label' => 'Ticket',    'sort_order' => 7230, 'default_checked' => false],
    ['name' => 'ticket.reply',            'label' => 'Ticket',    'sort_order' => 7240, 'default_checked' => false],

    // SCHEDULE SHIFT
    ['name' => 'schedule_shift.view',   'label' => 'Schedule Shift', 'sort_order' => 8000, 'default_checked' => false],
    ['name' => 'schedule_shift.create', 'label' => 'Schedule Shift', 'sort_order' => 8020, 'default_checked' => false],
    ['name' => 'schedule_shift.edit',   'label' => 'Schedule Shift', 'sort_order' => 8040, 'default_checked' => false],
    ['name' => 'schedule_shift.delete', 'label' => 'Schedule Shift', 'sort_order' => 8060, 'default_checked' => false],

    // ACTIVITY LOG
    ['name' => 'activity_log.view',   'label' => 'Activity Log', 'sort_order' => 9000, 'default_checked' => false],
    ['name' => 'activity_log.delete', 'label' => 'Activity Log', 'sort_order' => 9020, 'default_checked' => false],

    // Appraisal operational
    ['name' => 'appraisal.view',   'label' => 'Appraisal', 'sort_order' => 10000, 'default_checked' => true],
    ['name' => 'appraisal.create', 'label' => 'Appraisal', 'sort_order' => 10020, 'default_checked' => false],
    ['name' => 'appraisal.edit',   'label' => 'Appraisal', 'sort_order' => 10040, 'default_checked' => false],
    ['name' => 'appraisal.delete', 'label' => 'Appraisal', 'sort_order' => 10060, 'default_checked' => false],

    // LEAVE REQUEST
    ['name' => 'leave_request.view', 'label' => 'Leave Request', 'sort_order' => 11000, 'default_checked' => true],
    ['name' => 'leave_request.create', 'label' => 'Leave Request', 'sort_order' => 11020, 'default_checked' => true],
    ['name' => 'leave_request.edit', 'label' => 'Leave Request', 'sort_order' => 11030, 'default_checked' => true],
    ['name' => 'leave_request.delete', 'label' => 'Leave Request', 'sort_order' => 11040, 'default_checked' => false],
    ['name' => 'leave_request.approve', 'label' => 'Leave Request', 'sort_order' => 11050, 'default_checked' => false],
    ['name' => 'leave_request.reject', 'label' => 'Leave Request', 'sort_order' => 11070, 'default_checked' => false],
    ['name' => 'leave_request.cancel', 'label' => 'Leave Request', 'sort_order' => 11090, 'default_checked' => true],

    // LEAVE CHANGE REQUEST
    ['name' => 'leave_change_request.view', 'label' => 'Leave Change Request', 'sort_order' => 11100, 'default_checked' => true],
    ['name' => 'leave_change_request.create', 'label' => 'Leave Change Request', 'sort_order' => 11120, 'default_checked' => true],
    ['name' => 'leave_change_request.approve', 'label' => 'Leave Change Request', 'sort_order' => 11140, 'default_checked' => false],
    ['name' => 'leave_change_request.reject', 'label' => 'Leave Change Request', 'sort_order' => 11160, 'default_checked' => false],
    ['name' => 'leave_change_request.cancel', 'label' => 'Leave Change Request', 'sort_order' => 11180, 'default_checked' => true],

    // LEAVE CANCELLATION REQUEST
    ['name' => 'leave_cancellation_request.view', 'label' => 'Leave Cancel Request', 'sort_order' => 11200, 'default_checked' => true],
    ['name' => 'leave_cancellation_request.create', 'label' => 'Leave Cancel Request', 'sort_order' => 11220, 'default_checked' => true],
    ['name' => 'leave_cancellation_request.approve', 'label' => 'Leave Cancel Request', 'sort_order' => 11240, 'default_checked' => false],
    ['name' => 'leave_cancellation_request.reject', 'label' => 'Leave Cancel Request', 'sort_order' => 11260, 'default_checked' => false],
    ['name' => 'leave_cancellation_request.cancel', 'label' => 'Leave Cancel Request', 'sort_order' => 11280, 'default_checked' => true],

    // ATTENDANCE
    ['name' => 'attendance.view', 'label' => 'Attendance', 'sort_order' => 12000, 'default_checked' => true],
    ['name' => 'attendance.create', 'label' => 'Attendance', 'sort_order' => 12020, 'default_checked' => false],
    ['name' => 'attendance.edit', 'label' => 'Attendance', 'sort_order' => 12040, 'default_checked' => false],
    ['name' => 'attendance.delete', 'label' => 'Attendance', 'sort_order' => 12060, 'default_checked' => false],

    // HOLIDAY
    ['name' => 'holidays.view', 'label' => 'Holiday', 'sort_order' => 13000, 'default_checked' => true],
    ['name' => 'holidays.create', 'label' => 'Holiday', 'sort_order' => 13020, 'default_checked' => false],
    ['name' => 'holidays.edit', 'label' => 'Holiday', 'sort_order' => 13040, 'default_checked' => false],
    ['name' => 'holidays.delete', 'label' => 'Holiday', 'sort_order' => 13060, 'default_checked' => false],

    // MEETING
    ['name' => 'meeting.view_all',   'label' => 'Meeting', 'sort_order' => 14000, 'default_checked' => false],
    ['name' => 'meeting.view',       'label' => 'Meeting', 'sort_order' => 14010, 'default_checked' => true],
    ['name' => 'meeting.create',     'label' => 'Meeting', 'sort_order' => 14020, 'default_checked' => false],
    ['name' => 'meeting.edit',       'label' => 'Meeting', 'sort_order' => 14040, 'default_checked' => false],
    ['name' => 'meeting.delete',     'label' => 'Meeting', 'sort_order' => 14060, 'default_checked' => false],

    // EXPENSE
    ['name' => 'expense.view_all',   'label' => 'Expense', 'sort_order' => 15000, 'default_checked' => false],
    ['name' => 'expense.view',       'label' => 'Expense', 'sort_order' => 15010, 'default_checked' => false],
    ['name' => 'expense.create',     'label' => 'Expense', 'sort_order' => 15020, 'default_checked' => false],
    ['name' => 'expense.edit',       'label' => 'Expense', 'sort_order' => 15030, 'default_checked' => false],
    ['name' => 'expense.delete',     'label' => 'Expense', 'sort_order' => 15040, 'default_checked' => false],

    // CHECK EXPENSE
    ['name' => 'check_expense.view_all',   'label' => 'Check Expense', 'sort_order' => 15050, 'default_checked' => false],
    ['name' => 'check_expense.view',       'label' => 'Check Expense', 'sort_order' => 15060, 'default_checked' => false],
    ['name' => 'check_expense.create',     'label' => 'Check Expense', 'sort_order' => 15070, 'default_checked' => false],
    ['name' => 'check_expense.edit',       'label' => 'Check Expense', 'sort_order' => 15080, 'default_checked' => false],
    ['name' => 'check_expense.delete',     'label' => 'Check Expense', 'sort_order' => 15090, 'default_checked' => false],

    // REIMBURSEMENT
    ['name' => 'reimbursement.view_all',   'label' => 'Reimbursement', 'sort_order' => 15100, 'default_checked' => false],
    ['name' => 'reimbursement.view',       'label' => 'Reimbursement', 'sort_order' => 15110, 'default_checked' => false],
    ['name' => 'reimbursement.create',     'label' => 'Reimbursement', 'sort_order' => 15120, 'default_checked' => false],
    ['name' => 'reimbursement.edit',       'label' => 'Reimbursement', 'sort_order' => 15130, 'default_checked' => false],
    ['name' => 'reimbursement.status_change',       'label' => 'Reimbursement', 'sort_order' => 15140, 'default_checked' => false],
    ['name' => 'reimbursement.delete',     'label' => 'Reimbursement', 'sort_order' => 15150, 'default_checked' => false],

    // BROADCAST
    ['name' => 'broadcast.view',          'label' => 'Broadcast', 'sort_order' => 15210, 'default_checked' => false],
    ['name' => 'broadcast.create',        'label' => 'Broadcast', 'sort_order' => 15220, 'default_checked' => false],
    ['name' => 'broadcast.edit',          'label' => 'Broadcast', 'sort_order' => 15230, 'default_checked' => false],
    ['name' => 'broadcast.status_change', 'label' => 'Broadcast', 'sort_order' => 15240, 'default_checked' => false],
    ['name' => 'broadcast.delete',        'label' => 'Broadcast', 'sort_order' => 15250, 'default_checked' => false],

    //======================================================================
    // Requests Actions Start
    //======================================================================

    // TASK TIME LOG CHANGE REQUEST
    ['name' => 'task_time_log_change_request.approve_reject', 'label' => 'Requests - Task Time Log Change', 'sort_order' => 20000, 'default_checked' => false],
    ['name' => 'task_time_log_change_request.cancel', 'label' => 'Requests - Task Time Log Change', 'sort_order' => 20020, 'default_checked' => false],

    // HANDOFF
    ['name' => 'handoff_request.view_all',     'label' => 'Requests - Handoff', 'sort_order' => 21000, 'default_checked' => false],
    ['name' => 'handoff_request.view',         'label' => 'Requests - Handoff', 'sort_order' => 21020, 'default_checked' => true],
    ['name' => 'handoff_request.create',       'label' => 'Requests - Handoff', 'sort_order' => 21040, 'default_checked' => false],
    ['name' => 'handoff_request.note',         'label' => 'Requests - Handoff', 'sort_order' => 21060, 'default_checked' => false],

    // Break Request
    ['name' => 'break_request.approve_reject', 'label' => 'Requests - Break', 'sort_order' => 22000, 'default_checked' => false],
    ['name' => 'break_request.cancel', 'label' => 'Requests - Break', 'sort_order' => 22020, 'default_checked' => false],

    // Task Time Extend Request
    ['name' => 'task_time_extend_request.approve_reject', 'label' => 'Requests - Task Time Extend', 'sort_order' => 23000, 'default_checked' => false],
    ['name' => 'task_time_extend_request.cancel', 'label' => 'Requests - Task Time Extend', 'sort_order' => 23020, 'default_checked' => false],

    //======================================================================
    // Reports Modules Start
    //======================================================================

    // TIME TRACKING REPORT
    ['name' => 'reports.time_tracking_view',   'label' => 'Reports - Time Tracking', 'sort_order' => 30000, 'default_checked' => true],
    ['name' => 'reports.time_tracking_export', 'label' => 'Reports - Time Tracking', 'sort_order' => 30020, 'default_checked' => false],

    // DAILY TIME REPORT
    ['name' => 'reports.daily_time_view',   'label' => 'Reports - Daily Time', 'sort_order' => 31000, 'default_checked' => true],
    ['name' => 'reports.daily_time_export', 'label' => 'Reports - Daily Time', 'sort_order' => 31020, 'default_checked' => false],

    // PRODUCTIVITY REPORT
    ['name' => 'reports.productivity_view',   'label' => 'Reports - Productivity', 'sort_order' => 32000, 'default_checked' => true],
    ['name' => 'reports.productivity_export', 'label' => 'Reports - Productivity', 'sort_order' => 32020, 'default_checked' => false],

    // PROJECT REPORT
    ['name' => 'reports.project_view',   'label' => 'Reports - Project', 'sort_order' => 33000, 'default_checked' => false],
    ['name' => 'reports.project_export', 'label' => 'Reports - Project', 'sort_order' => 33020, 'default_checked' => false],

    // MILESTONE REPORT
    ['name' => 'reports.milestone_view',   'label' => 'Reports - Milestone', 'sort_order' => 34000, 'default_checked' => false],
    ['name' => 'reports.milestone_export', 'label' => 'Reports - Milestone', 'sort_order' => 34020, 'default_checked' => false],

    // SPRINT REPORT
    ['name' => 'reports.sprint_view',   'label' => 'Reports - Sprint', 'sort_order' => 35000, 'default_checked' => false],
    ['name' => 'reports.sprint_export', 'label' => 'Reports - Sprint', 'sort_order' => 35020, 'default_checked' => false],

    // TASK REPORT
    ['name' => 'reports.task_view',   'label' => 'Reports - Task', 'sort_order' => 36000, 'default_checked' => false],
    ['name' => 'reports.task_export', 'label' => 'Reports - Task', 'sort_order' => 36020, 'default_checked' => false],

    //======================================================================
    // Settings Modules Start
    //======================================================================

    // ROLE
    ['name' => 'role.view',   'label' => 'Settings - Role', 'sort_order' => 50000, 'default_checked' => false],
    ['name' => 'role.create', 'label' => 'Settings - Role', 'sort_order' => 50020, 'default_checked' => false],
    ['name' => 'role.edit',   'label' => 'Settings - Role', 'sort_order' => 50040, 'default_checked' => false],
    ['name' => 'role.delete', 'label' => 'Settings - Role', 'sort_order' => 50060, 'default_checked' => false],

    // SHIFT
    ['name' => 'shift.view',   'label' => 'Settings - Shift', 'sort_order' => 51000, 'default_checked' => false],
    ['name' => 'shift.create', 'label' => 'Settings - Shift', 'sort_order' => 51020, 'default_checked' => false],
    ['name' => 'shift.edit',   'label' => 'Settings - Shift', 'sort_order' => 51040, 'default_checked' => false],
    ['name' => 'shift.delete', 'label' => 'Settings - Shift', 'sort_order' => 51060, 'default_checked' => false],

    // DEPARTMENT
    ['name' => 'department.view',   'label' => 'Settings - Department', 'sort_order' => 52000, 'default_checked' => false],
    ['name' => 'department.create', 'label' => 'Settings - Department', 'sort_order' => 52020, 'default_checked' => false],
    ['name' => 'department.edit',   'label' => 'Settings - Department', 'sort_order' => 52040, 'default_checked' => false],
    ['name' => 'department.delete', 'label' => 'Settings - Department', 'sort_order' => 52060, 'default_checked' => false],

    // DESIGNATION
    ['name' => 'designation.view',   'label' => 'Settings - Designation', 'sort_order' => 53000, 'default_checked' => false],
    ['name' => 'designation.create', 'label' => 'Settings - Designation', 'sort_order' => 53020, 'default_checked' => false],
    ['name' => 'designation.edit',   'label' => 'Settings - Designation', 'sort_order' => 53040, 'default_checked' => false],
    ['name' => 'designation.delete', 'label' => 'Settings - Designation', 'sort_order' => 53060, 'default_checked' => false],

    // TECHNOLOGY
    ['name' => 'technology.view',   'label' => 'Settings - Technology', 'sort_order' => 54000, 'default_checked' => false],
    ['name' => 'technology.create', 'label' => 'Settings - Technology', 'sort_order' => 54020, 'default_checked' => false],
    ['name' => 'technology.edit',   'label' => 'Settings - Technology', 'sort_order' => 54040, 'default_checked' => false],
    ['name' => 'technology.delete', 'label' => 'Settings - Technology', 'sort_order' => 54060, 'default_checked' => false],

    // INDUSTRY
    ['name' => 'industry.view',   'label' => 'Settings - Industry', 'sort_order' => 56000, 'default_checked' => false],
    ['name' => 'industry.create', 'label' => 'Settings - Industry', 'sort_order' => 56020, 'default_checked' => false],
    ['name' => 'industry.edit',   'label' => 'Settings - Industry', 'sort_order' => 56040, 'default_checked' => false],
    ['name' => 'industry.delete', 'label' => 'Settings - Industry', 'sort_order' => 56060, 'default_checked' => false],

    // PROJECT SETTINGS
    ['name' => 'project_settings.view',   'label' => 'Settings - Project Settings', 'sort_order' => 57000, 'default_checked' => false],
    ['name' => 'project_settings.create', 'label' => 'Settings - Project Settings', 'sort_order' => 57020, 'default_checked' => false],
    ['name' => 'project_settings.edit',   'label' => 'Settings - Project Settings', 'sort_order' => 57040, 'default_checked' => false],
    ['name' => 'project_settings.delete', 'label' => 'Settings - Project Settings', 'sort_order' => 57060, 'default_checked' => false],

    // REPORT SETTINGS
    ['name' => 'report_settings.manage', 'label' => 'Settings - Report Settings', 'sort_order' => 58000, 'default_checked' => false],

    // TASK SETTINGS
    ['name' => 'task_settings.view',   'label' => 'Settings - Task Settings', 'sort_order' => 61000, 'default_checked' => false],
    ['name' => 'task_settings.create', 'label' => 'Settings - Task Settings', 'sort_order' => 61020, 'default_checked' => false],
    ['name' => 'task_settings.edit',   'label' => 'Settings - Task Settings', 'sort_order' => 61040, 'default_checked' => false],
    ['name' => 'task_settings.delete', 'label' => 'Settings - Task Settings', 'sort_order' => 61060, 'default_checked' => false],

    // KPI
    ['name' => 'kpi.view',   'label' => 'Settings - KPI', 'sort_order' => 62000, 'default_checked' => false],
    ['name' => 'kpi.create', 'label' => 'Settings - KPI', 'sort_order' => 62020, 'default_checked' => false],
    ['name' => 'kpi.edit',   'label' => 'Settings - KPI', 'sort_order' => 62040, 'default_checked' => false],
    ['name' => 'kpi.delete', 'label' => 'Settings - KPI', 'sort_order' => 62060, 'default_checked' => false],

    // Project checklist template
    ['name' => 'checklist_template.view',   'label' => 'Settings - Checklist Template', 'sort_order' => 63000, 'default_checked' => false],
    ['name' => 'checklist_template.create', 'label' => 'Settings - Checklist Template', 'sort_order' => 63020, 'default_checked' => false],
    ['name' => 'checklist_template.edit',   'label' => 'Settings - Checklist Template', 'sort_order' => 63040, 'default_checked' => false],
    ['name' => 'checklist_template.delete', 'label' => 'Settings - Checklist Template', 'sort_order' => 63060, 'default_checked' => false],

    // Appraisal Settings
    ['name' => 'appraisal_settings.view',   'label' => 'Settings - Appraisal', 'sort_order' => 64000, 'default_checked' => false],
    ['name' => 'appraisal_settings.create', 'label' => 'Settings - Appraisal', 'sort_order' => 64020, 'default_checked' => false],
    ['name' => 'appraisal_settings.edit',   'label' => 'Settings - Appraisal', 'sort_order' => 64040, 'default_checked' => false],
    ['name' => 'appraisal_settings.delete', 'label' => 'Settings - Appraisal', 'sort_order' => 64060, 'default_checked' => false],

    // MEETING SETTINGS
    ['name' => 'meeting_settings.view',   'label' => 'Settings - Meeting', 'sort_order' => 65000, 'default_checked' => false],
    ['name' => 'meeting_settings.create', 'label' => 'Settings - Meeting', 'sort_order' => 65020, 'default_checked' => false],
    ['name' => 'meeting_settings.edit',   'label' => 'Settings - Meeting', 'sort_order' => 65040, 'default_checked' => false],
    ['name' => 'meeting_settings.delete', 'label' => 'Settings - Meeting', 'sort_order' => 65060, 'default_checked' => false],

    // LEAVE TYPES
    ['name' => 'leave_types.view',   'label' => 'Settings - Leave Types', 'sort_order' => 68000, 'default_checked' => false],
    ['name' => 'leave_types.create', 'label' => 'Settings - Leave Types', 'sort_order' => 68020, 'default_checked' => false],
    ['name' => 'leave_types.edit',   'label' => 'Settings - Leave Types', 'sort_order' => 68040, 'default_checked' => false],
    ['name' => 'leave_types.delete', 'label' => 'Settings - Leave Types', 'sort_order' => 68060, 'default_checked' => false],

    // Company Expenses
    ['name' => 'company_expenses.view',   'label' => 'Settings - Company Expenses', 'sort_order' => 69000, 'default_checked' => false],
    ['name' => 'company_expenses.create', 'label' => 'Settings - Company Expenses', 'sort_order' => 69020, 'default_checked' => false],
    ['name' => 'company_expenses.edit',   'label' => 'Settings - Company Expenses', 'sort_order' => 69040, 'default_checked' => false],
    ['name' => 'company_expenses.delete', 'label' => 'Settings - Company Expenses', 'sort_order' => 69060, 'default_checked' => false],

    // Server & Hosting
    ['name' => 'server_hosting.view',   'label' => 'Settings - Server & Hosting', 'sort_order' => 69100, 'default_checked' => false],
    ['name' => 'server_hosting.create', 'label' => 'Settings - Server & Hosting', 'sort_order' => 69120, 'default_checked' => false],
    ['name' => 'server_hosting.edit',   'label' => 'Settings - Server & Hosting', 'sort_order' => 69140, 'default_checked' => false],
    ['name' => 'server_hosting.delete', 'label' => 'Settings - Server & Hosting', 'sort_order' => 69160, 'default_checked' => false],

    // Broadcast Settings
    ['name' => 'broadcast_settings.view',   'label' => 'Settings - Broadcast Settings', 'sort_order' => 69200, 'default_checked' => false],
    ['name' => 'broadcast_settings.create', 'label' => 'Settings - Broadcast Settings', 'sort_order' => 69220, 'default_checked' => false],
    ['name' => 'broadcast_settings.edit',   'label' => 'Settings - Broadcast Settings', 'sort_order' => 69240, 'default_checked' => false],
    ['name' => 'broadcast_settings.delete', 'label' => 'Settings - Broadcast Settings', 'sort_order' => 69260, 'default_checked' => false],

    // Data Sync
    ['name' => 'data_sync_settings.view',   'label' => 'Settings - Data Sync', 'sort_order' => 69300, 'default_checked' => false],
    ['name' => 'data_sync_settings.create', 'label' => 'Settings - Data Sync', 'sort_order' => 69320, 'default_checked' => false],
    ['name' => 'data_sync_settings.edit',   'label' => 'Settings - Data Sync', 'sort_order' => 69340, 'default_checked' => false],
    ['name' => 'data_sync_settings.delete', 'label' => 'Settings - Data Sync', 'sort_order' => 69360, 'default_checked' => false],

    // Ticket Settings
    ['name' => 'ticket_settings.view', 'label' => 'Settings - Ticket Settings', 'sort_order' => 69400, 'default_checked' => false],
    ['name' => 'ticket_settings.create', 'label' => 'Settings - Ticket Settings', 'sort_order' => 69410, 'default_checked' => false],
    ['name' => 'ticket_settings.edit', 'label' => 'Settings - Ticket Settings', 'sort_order' => 69420, 'default_checked' => false],
    ['name' => 'ticket_settings.delete', 'label' => 'Settings - Ticket Settings', 'sort_order' => 69440, 'default_checked' => false],

    // SMO SETTINGS
    ['name' => 'smo_settings.view', 'label' => 'Settings - SMO Settings', 'sort_order' => 69500, 'default_checked' => false,],
    ['name' => 'smo_settings.create', 'label' => 'Settings - SMO Settings', 'sort_order' => 69510, 'default_checked' => false,],
    ['name' => 'smo_settings.edit', 'label' => 'Settings - SMO Settings', 'sort_order' => 69520, 'default_checked' => false,],
    ['name' => 'smo_settings.delete', 'label' => 'Settings - SMO Settings', 'sort_order' => 69530, 'default_checked' => false,],

    // ---------------------------------------------------------------------------------------------------------------------------------
    // CONFIGURATION  -- Last Settings Module
    ['name' => 'configuration.view', 'label' => 'Settings - Configuration', 'sort_order' => 100000, 'default_checked' => false],
    ['name' => 'configuration.edit', 'label' => 'Settings - Configuration', 'sort_order' => 100020, 'default_checked' => false],

];
