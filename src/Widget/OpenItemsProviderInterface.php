<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Widget;

/**
 * Adds a kind of content to the tile "Open drafts" (events, testimonials, ...). Implement this interface in a service: it
 * is found automatically (autoconfiguration tags it with "sulu_dashboard.open_items_provider"). The tile lists the
 * pages and articles itself; every provider adds its entries and one entry to the type filter.
 *
 * The interface is small on purpose and only changes in major versions.
 */
interface OpenItemsProviderInterface
{
    /**
     * Unique key of the kind of content, lower case letters, digits and underscores ("events"). "pages" and "articles"
     * belong to the tile itself.
     */
    public function getResourceKey(): string;

    /**
     * Name of the kind of content, in plural, for the type filter: a translation key of the admin domain, or plain
     * text ("sulu_event.events").
     */
    public function getTitle(): string;

    /**
     * Icon in front of the type, the name of an icon of Sulu's icon font ("su-calendar").
     */
    public function getIcon(): string;

    /**
     * Name of the Sulu admin view that edits an entry. The tile opens it with the attributes "id" and "locale" and the
     * "editAttributes" of the entry, if it has any ("sulu_event.event.edit_tabs").
     */
    public function getEditView(): string;

    /**
     * Sulu security context the user needs (view permission) to see this kind of content, or null for everyone who may
     * use the dashboard. Without the permission the provider is not asked and its type is not offered.
     */
    public function getSecurityContext(): ?string;

    /**
     * The entries whose current state is not live: never published, unpublished changes or in review. At most $limit,
     * newest change first. Every entry is an array with:
     *
     * - id (string), title (string)
     * - workflowPlace: "unpublished", "draft", "review" or "review_draft", as in Sulu's content workflow
     * - changed: date and time of the last change ("2026-12-01 10:30:00" or ISO 8601)
     * - changerId (int|null) and changer (string, display name): who made the last change; both optional
     * - typeTitle (string): shown in the column "Type", for example the title of the template; optional, the title of
     *   the provider is shown without it
     * - editAttributes (array): further attributes of the edit view, for example a webspace; optional
     *
     * Permissions of single entries (a webspace, a category) are the business of the provider.
     *
     * @return list<array<string, mixed>>
     */
    public function getOpenItems(string $locale, int $limit): array;
}
