<?php

return [

    //colors for notification types
    //#22C55E - green
    //#FFC837 - yellow
    //#2DD4BF - teal

    //-------------Project Management-------------
    'project_assigned' => [
        'label' => 'Project Assigned',
        'subtitle' => 'Project team and membership changes.',
        'group' => 'Project Management',
        'action' => 'project_assigned',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>
                <path d="M18 22h24v16H18V22zm2 2v12h20V24H20zm4 3h12v2H24v-2zm0 4h10v2H24v-2z" fill="white"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 2
    ],

    'project_status_changed' => [
        'label' => 'Project Status Change',
        'subtitle' => "Project status is updated.",
        'group' => 'Project Management',
        'action' => 'project_status_changed',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <path d="M20 31a10 10 0 0 1 17-7" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                <path d="M37 24v6h-6" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M40 29a10 10 0 0 1-17 7" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                <path d="M23 36v-6h6" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="30" cy="30" r="3.5" fill="white"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 3
    ],

    'project_stage_changed' => [
        'label' => 'Project Stage Change',
        'subtitle' => 'Project moves between stages.',
        'group' => 'Project Management',
        'action' => 'project_stage_changed',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>
                <rect x="17" y="22" width="8" height="8" rx="2" fill="white"/>
                <rect x="34" y="22" width="8" height="8" rx="2" fill="white"/>
                <rect x="25.5" y="36" width="8" height="8" rx="2" fill="white"/>
                <path d="M25 26h9" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M38 30v3c0 3-2 5-5 5h-.5" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M31 34.5l2.5 3.5-3.5 2.5" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 4
    ],

    'project_timeline_changed' => [
        'label' => 'Project Timeline',
        'subtitle' => 'Project, milestone, and sprint timeline updates.',
        'group' => 'Project Management',
        'action' => 'project_timeline_changed',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>
                <rect x="18" y="20" width="24" height="20" rx="3" fill="white"/>
                <path d="M18 27h24" stroke="#FFC837" stroke-width="2"/>
                <path d="M24 17v6M36 17v6" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <circle cx="24" cy="33" r="2" fill="#FFC837"/>
                <circle cx="30" cy="33" r="2" fill="#FFC837"/>
                <circle cx="36" cy="33" r="2" fill="#FFC837"/>
                <path d="M24 38h12" stroke="#FFC837" stroke-width="2" stroke-linecap="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 5
    ],

    //-------------Task Management----------------
    'task_assigned' => [
        'label' => 'Task Assigned',
        'subtitle' => 'Tasks are assigned or reassigned.',
        'group' => 'Task Management',
        'action' => 'task_assigned',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>

                <!-- clipboard -->
                <rect x="22" y="20" width="16" height="20" rx="2" fill="white"/>

                <!-- lines -->
                <path d="M25 26h10M25 30h10M25 34h7" stroke="#2DD4BF" stroke-width="2" stroke-linecap="round"/>

                <!-- small plus badge (new task) -->
                <circle cx="40" cy="22" r="6" fill="#0F766E"/>
                <path d="M40 19v6M37 22h6" stroke="white" stroke-width="2" stroke-linecap="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 3
    ],

    'task_status_changed' => [
        'label' => 'Task Status Updated',
        'subtitle' => 'Task status changes.',
        'group' => 'Task Management',
        'action' => 'task_status_changed',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>

                <!-- circular arrows -->
                <path d="M38 24a10 10 0 1 0 2 8" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                <path d="M40 24v6h-6" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>

                <!-- status dot -->
                <circle cx="30" cy="30" r="4" fill="white"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 5
    ],

    'task_timeline_changed' => [
        'label' => 'Task Timeline',
        'subtitle' => 'Task due dates or estimated time are updated.',
        'group' => 'Task Management',
        'action' => 'task_timeline_changed',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <rect x="18" y="20" width="24" height="20" rx="3" fill="white"/>
                <path d="M18 27h24" stroke="#22C55E" stroke-width="2"/>
                <path d="M24 17v6M36 17v6" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M24 33h12" stroke="#22C55E" stroke-width="2" stroke-linecap="round"/>
                <path d="M24 38h8" stroke="#22C55E" stroke-width="2" stroke-linecap="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 6
    ],

    //-------------Ticket Management--------------
    'ticket_created' => [
        'label' => 'Ticket Created',
        'subtitle' => 'New support tickets are created.',
        'group' => 'Ticket Management',
        'action' => 'ticket_created',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>
                <path d="M18 23a2 2 0 0 1 2-2h20a2 2 0 0 1 2 2v4a3 3 0 0 0 0 6v4a2 2 0 0 1-2 2H20a2 2 0 0 1-2-2v-4a3 3 0 0 0 0-6v-4z" fill="white"/>
                <path d="M27 30h6M30 27v6" stroke="#2DD4BF" stroke-width="2.5" stroke-linecap="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 1
    ],

    'ticket_status_changed' => [
        'label' => 'Ticket Status Change',
        'subtitle' => 'Ticket status is updated.',
        'group' => 'Ticket Management',
        'action' => 'ticket_status_changed',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <path d="M20 31a10 10 0 0 1 17-7" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                <path d="M37 24v6h-6" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M40 29a10 10 0 0 1-17 7" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round"/>
                <path d="M23 36v-6h6" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="30" cy="30" r="3.5" fill="white"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 2
    ],

    'ticket_reply' => [
        'label' => 'Ticket Reply',
        'subtitle' => 'New replies or internal notes are added to a ticket.',
        'group' => 'Ticket Management',
        'action' => 'ticket_reply',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>
                <path d="M18 22a3 3 0 0 1 3-3h18a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H27l-6 5v-5h0a3 3 0 0 1-3-3V22z" fill="white"/>
                <path d="M24 26h12M24 30h8" stroke="#FFC837" stroke-width="2.2" stroke-linecap="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 3
    ],

    //-------------Team & Shift-------------------
    'team_assigned' => [
        'label' => 'Team Assigned',
        'subtitle' => 'Assigned to a team.',
        'group' => 'Team & Shift',
        'action' => 'team_assigned',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <path d="M22 26a4 4 0 1 1 8 0a4 4 0 1 1-8 0zm10 2c0-2.2 1.8-4 4-4s4 1.8 4 4-1.8 4-4 4-4-1.8-4-4zm-14 12c0-4 4-6 8-6s8 2 8 6v2H18v-2zm16 0c.2-1.5.8-2.8 2-3.8c1.2-1 2.8-1.2 4.5-1.2V40h-6.5z" fill="white"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 1
    ],

    'shift_assigned' => [
        'label' => 'Shift Scheduled',
        'subtitle' => 'Shifts are assigned or updated.',
        'group' => 'Team & Shift',
        'action' => 'shift_scheduled',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>
                <path d="M18 20h24v4H18v-4zm0 8h24v4H18v-4zm0 8h18v4H18v-4z" fill="white"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 2
    ],

    'appraisal_assigned' => [
        'label' => 'Appraisal Assigned',
        'subtitle' => 'An appraisal is assigned to you.',
        'group' => 'Team & Shift',
        'action' => 'appraisal_assigned',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>
                <rect x="20" y="17" width="20" height="26" rx="3" fill="white"/>
                <path d="M25 24h10M25 29h10M25 34h6" stroke="#FFC837" stroke-width="2" stroke-linecap="round"/>
                <circle cx="39" cy="39" r="7" fill="#B7791F"/>
                <path d="M39 35.5v7M35.5 39h7" stroke="white" stroke-width="2" stroke-linecap="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 3
    ],

    'appraisal_submitted' => [
        'label' => 'Appraisal Submitted',
        'subtitle' => 'An appraisal review is submitted.',
        'group' => 'Team & Shift',
        'action' => 'appraisal_submitted',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <rect x="20" y="17" width="20" height="26" rx="3" fill="white"/>
                <path d="M25 24h10M25 29h10M25 34h6" stroke="#22C55E" stroke-width="2" stroke-linecap="round"/>
                <circle cx="39" cy="39" r="7" fill="#15803D"/>
                <path d="M35.5 39l2.2 2.2 4.3-4.5" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 4
    ],

    //-------------Requests & Approvals-----------
    'task_request' => [
        'label' => 'Task Request',
        'subtitle' => 'Task-related requests requiring attention.',
        'group' => 'Requests & Approvals',
        'action' => 'task_request',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>
                <rect x="20" y="17" width="18" height="24" rx="3" fill="white"/>
                <rect x="25" y="14" width="8" height="5" rx="2" fill="white"/>
                <path d="M24 25h10M24 30h8M24 35h6" stroke="#099f38" stroke-width="2" stroke-linecap="round"/>
                <circle cx="40" cy="36" r="6" fill="#06752A"/>
                <path d="M37.5 36h5M40 33.5v5" stroke="white" stroke-width="2" stroke-linecap="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 6
    ],

    'task_log_request' => [
        'label' => 'Task Log Request',
        'subtitle' => 'Task log review or approval requests.',
        'group' => 'Requests & Approvals',
        'action' => 'task_log_request',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <rect x="18" y="18" width="16" height="22" rx="3" fill="white"/>
                <path d="M22 24h8M22 29h8M22 34h5" stroke="#22C55E" stroke-width="2" stroke-linecap="round"/>
                <circle cx="39" cy="31" r="8" stroke="white" stroke-width="2.5"/>
                <path d="M39 27v4l3 2" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 7
    ],

    'handoff_request' => [
        'label' => 'Handoff Request',
        'subtitle' => 'Task handoff requests are submitted.',
        'group' => 'Requests & Approvals',
        'action' => 'handoff_request',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>
                <circle cx="22" cy="24" r="4" fill="white"/>
                <circle cx="38" cy="36" r="4" fill="white"/>
                <path d="M16 42c0-4 3.5-7 8-7h2" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M34 18h2c4.5 0 8 3 8 7" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M24 30h10" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M31 27l3 3-3 3" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M36 30H26" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M29 33l-3-3 3-3" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 7
    ],

    'break_request' => [
        'label' => 'Break Request',
        'subtitle' => 'Break requests are submitted or updated.',
        'group' => 'Requests & Approvals',
        'action' => 'break_request',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>
                <circle cx="22" cy="24" r="4" fill="white"/>
                <circle cx="38" cy="36" r="4" fill="white"/>
                <path d="M16 42c0-4 3.5-7 8-7h2" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M34 18h2c4.5 0 8 3 8 7" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M24 30h10" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M31 27l3 3-3 3" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M36 30H26" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M29 33l-3-3 3-3" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 8
    ],

    'task_time_extension_request' => [
        'label' => 'Task Time Extension Request',
        'subtitle' => 'Task time extension requests are submitted or updated.',
        'group' => 'Requests & Approvals',
        'action' => 'task_time_extension_request',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <rect x="18" y="18" width="16" height="22" rx="3" fill="white"/>
                <path d="M22 24h8M22 29h8M22 34h5" stroke="#22C55E" stroke-width="2" stroke-linecap="round"/>
                <circle cx="39" cy="31" r="8" stroke="white" stroke-width="2.5"/>
                <path d="M39 27v4l3 2" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 9
    ],

    //-------------Meeting & Leaves---------------
    'meeting_assigned' => [
        'label' => 'Meeting Assigned',
        'subtitle' => 'A meeting is assigned to you.',
        'group' => 'Meeting & Leaves',
        'action' => 'meeting_assigned',
        'icon_bg' => '#2DD4BF',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#2DD4BF"/>
                <rect x="18" y="20" width="24" height="22" rx="3" fill="white"/>
                <path d="M18 26h24" stroke="#2DD4BF" stroke-width="2"/>
                <path d="M24 17v5M36 17v5" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <circle cx="30" cy="31" r="3" fill="#2DD4BF"/>
                <path d="M24 38c0-2.2 2.7-3.5 6-3.5s6 1.3 6 3.5" stroke="#2DD4BF" stroke-width="2" stroke-linecap="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 1
    ],

    'meeting_status_change' => [
        'label' => 'Meeting Status Change',
        'subtitle' => 'A meeting status is changed.',
        'group' => 'Meeting & Leaves',
        'action' => 'meeting_status_change',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>
                <rect x="18" y="20" width="24" height="22" rx="3" fill="white"/>
                <path d="M18 26h24" stroke="#22C55E" stroke-width="2"/>
                <path d="M24 17v5M36 17v5" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M26 34.5a5.5 5.5 0 1 1 9.5-3" stroke="#22C55E" stroke-width="2" stroke-linecap="round"/>
                <path d="M36 29v3h-3" stroke="#22C55E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 2
    ],

    'meeting_reminder' => [
        'label' => 'Meeting Reminder',
        'subtitle' => 'Meeting reminder.',
        'group' => 'Meeting & Leaves',
        'action' => 'meeting_reminder',
        'icon_bg' => '#FFC837',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#FFC837"/>
                <rect x="18" y="20" width="24" height="22" rx="3" fill="white"/>
                <path d="M18 26h24" stroke="#FFC837" stroke-width="2"/>
                <path d="M24 17v5M36 17v5" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M30 29.5c-2 0-3.5 1.5-3.5 3.5v2h7v-2c0-2-1.5-3.5-3.5-3.5z" stroke="#FFC837" stroke-width="1.8" fill="#FFC837"/>
                <path d="M25 35h10" stroke="#FFC837" stroke-width="2" stroke-linecap="round"/>
                <circle cx="30" cy="37.5" r="1.2" fill="#FFC837"/>
            </svg>
            ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 3
    ],

    /*
    |--------------------------------------------------------------------------
    | Leave Management
    |--------------------------------------------------------------------------
    */
    'leave_request' => [
        'label' => 'Leave Request',
        'subtitle' => 'Leave requests are submitted, updated, approved, rejected, or cancelled.',
        'group' => 'Meeting & Leaves',
        'action' => 'leave_request',
        'icon_bg' => '#22C55E',
        'icon' => '
            <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="30" cy="30" r="30" fill="#22C55E"/>

                <!-- Calendar -->
                <rect x="18" y="19" width="24" height="22" rx="3" fill="white"/>
                <path d="M18 26h24" stroke="#22C55E" stroke-width="2"/>
                <path d="M24 16v6M36 16v6"
                      stroke="white"
                      stroke-width="2.5"
                      stroke-linecap="round"/>

                <!-- Leave/check mark -->
                <path d="M24 32l4 4 8-8"
                      stroke="#22C55E"
                      stroke-width="2.5"
                      stroke-linecap="round"
                      stroke-linejoin="round"/>
            </svg>
        ',
        'in_app' => true,
        'email' => true,
        'sort_order' => 4
    ],

];
