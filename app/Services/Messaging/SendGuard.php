<?php

namespace App\Services\Messaging;

use App\Models\Contact;
use App\Models\MessageTemplate;

/**
 * WhatsApp's rules, enforced before anything is queued:
 * - opted-out contacts never get messages;
 * - free-form text and files only inside the 24h customer service window;
 * - outside it, only approved templates, and only to opted-in contacts unless
 *   the sender explicitly accepts the risk (cold outreach).
 */
class SendGuard
{
    public function assertWorkspaceCanSend(Contact $contact): void
    {
        $workspace = $contact->workspace;
        if (! $workspace->isActive()) {
            throw new SendNotAllowed('This workspace is suspended.');
        }
        if (! $workspace->isConnected()) {
            throw new SendNotAllowed('Connect a WhatsApp number in Settings first.');
        }
        if ($contact->hasOptedOut()) {
            throw new SendNotAllowed('This contact opted out of WhatsApp messages.');
        }
    }

    public function assertCanSendFreeForm(Contact $contact): void
    {
        $this->assertWorkspaceCanSend($contact);
        if (! $contact->serviceWindowOpen()) {
            throw new SendNotAllowed('The 24-hour window is closed. Send an approved template instead.');
        }
    }

    public function assertCanSendTemplate(Contact $contact, MessageTemplate $template, bool $allowWithoutOptIn = false): void
    {
        $this->assertWorkspaceCanSend($contact);
        if (! $template->isApproved()) {
            throw new SendNotAllowed('Template "'.$template->name.'" is not approved by Meta yet.');
        }
        if (! $contact->hasOptedIn() && ! $contact->serviceWindowOpen() && ! $allowWithoutOptIn) {
            throw new SendNotAllowed('This contact has not opted in. Record their opt-in, or confirm the cold send.');
        }
    }
}
