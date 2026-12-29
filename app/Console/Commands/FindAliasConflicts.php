<?php

namespace App\Console\Commands;

use App\Models\BioPage;
use App\Models\Link;
use Illuminate\Console\Command;

/**
 * Lists links that hide a bio page because both use the same path. New clashes are
 * refused when a link or page is saved; this finds ones created before that check.
 * Read-only: the operator decides whether to delete the link or rename the page.
 */
class FindAliasConflicts extends Command
{
    protected $signature = 'links:conflicts';

    protected $description = 'List links that hide a bio page with the same address.';

    public function handle(): int
    {
        $rows = [];
        BioPage::query()->select(['id', 'user_id', 'slug'])->chunkById(200, function ($pages) use (&$rows) {
            foreach ($pages as $page) {
                $links = Link::with('domain')
                    ->whereRaw('LOWER(alias) = ?', [strtolower($page->slug)])
                    ->whereHas('domain', fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $page->user_id))
                    ->get();
                foreach ($links as $link) {
                    $rows[] = [$page->slug, $page->id, $page->user_id, $link->id, $link->user_id, $link->domain->host, $link->long_url];
                }
            }
        });

        if ($rows === []) {
            $this->info('No conflicts found.');

            return self::SUCCESS;
        }

        $this->table(['Path', 'Bio page', 'Page owner', 'Link', 'Link owner', 'Domain', 'Link goes to'], $rows);
        $this->warn(count($rows).' link(s) hide a bio page. Delete the link or rename the page to fix each one.');

        return self::FAILURE;
    }
}
