<?php

namespace App\View\Composers;

use App\Models\User;
use App\Services\Layout\RequestMenuBadgeService;
use App\Services\TicketService;
use Illuminate\View\View;

class SidebarComposer
{
    public function __construct(
        private readonly RequestMenuBadgeService $badgeService,
        private readonly TicketService $ticketService
    ) {}

    public function compose(View $view): void
    {
        $user = auth()->user();

        $internalTicketUnreadCount = 0;
        if ($user instanceof User && ($user->is_super_admin || $user->canAny(['ticket.view', 'ticket.view_all']))) {
            $internalTicketUnreadCount = $this->ticketService->getInternalUnreadTicketCount($user);
        }

        $view->with([
            'requestMenuBadges' => $this->badgeService->getPendingCountsForUser($user),
            'internalTicketUnreadCount' => $internalTicketUnreadCount,
        ]);
    }
}
