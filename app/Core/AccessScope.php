<?php
declare(strict_types=1);

namespace App\Core;

/**
 * The resolved set of hierarchy nodes a (non-staff) user may see.
 *
 * The hierarchy is Client > Site > Plant > Section > Unit. A user's grants are
 * collected into one id-list per tier. Because every scoped table carries (or
 * joins to) a column for each tier, "is this row under a node the user was
 * granted?" is a single OR across those columns. Downward inheritance is
 * automatic: a client grant matches every row whose client_id is in the list,
 * regardless of its site/plant/section/unit.
 *
 * A NULL AccessScope (see Auth::accessScope) means "staff - no restriction".
 * An AccessScope with every list empty denies everything (a client user with no
 * grants sees nothing, rather than failing open).
 */
final class AccessScope
{
    /** Tier names, broadest first. */
    public const TIERS = ['client', 'site', 'plant', 'section', 'unit'];

    /**
     * @param int[] $clientIds  granted whole-client nodes
     * @param int[] $siteIds    granted site nodes
     * @param int[] $plantIds   granted plant nodes
     * @param int[] $sectionIds granted section nodes
     * @param int[] $unitIds    granted unit/asset nodes
     */
    public function __construct(
        public readonly array $clientIds = [],
        public readonly array $siteIds = [],
        public readonly array $plantIds = [],
        public readonly array $sectionIds = [],
        public readonly array $unitIds = []
    ) {}

    public function isEmpty(): bool
    {
        return $this->clientIds === [] && $this->siteIds === [] && $this->plantIds === []
            && $this->sectionIds === [] && $this->unitIds === [];
    }

    /** @return array<string,int[]> tier => granted ids */
    private function byTier(): array
    {
        return [
            'client'  => $this->clientIds,
            'site'    => $this->siteIds,
            'plant'   => $this->plantIds,
            'section' => $this->sectionIds,
            'unit'    => $this->unitIds,
        ];
    }

    /**
     * Build an SQL predicate that is TRUE when a row is in scope.
     *
     * Pass a map of tier => column expression as it appears in the query, e.g.
     *   ['client'=>'s.client_id','site'=>'s.site_id','plant'=>'s.plant_id',
     *    'section'=>'s.section_id','unit'=>'s.asset_id']
     * Omit (or pass null for) a tier the query cannot express, and grants of that
     * tier are simply not applied.
     *
     * Returns [sqlFragment, params]. The fragment is always parenthesised and
     * safe to AND into a WHERE. An empty scope yields '0' (matches nothing).
     *
     * @param array<string,?string> $cols
     * @return array{0:string,1:array<int,int>}
     */
    public function predicate(array $cols): array
    {
        $parts  = [];
        $params = [];

        foreach ($this->byTier() as $tier => $ids) {
            $col = $cols[$tier] ?? null;
            if ($col === null || $ids === []) {
                continue;
            }
            $parts[] = $col . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        if ($parts === []) {
            return ['0', []];
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * True when a resource sits under one of the granted nodes. Pass the
     * resource's ids per tier, e.g.
     *   ['client'=>5,'site'=>12,'plant'=>3,'section'=>8,'unit'=>30]
     * Any tier may be null/absent. Mirrors predicate() in PHP for authorising a
     * single record (e.g. "may this user delete this sample?").
     *
     * @param array<string,int|null> $ids
     */
    public function matches(array $ids): bool
    {
        foreach ($this->byTier() as $tier => $granted) {
            $id = $ids[$tier] ?? null;
            if ($id !== null && $granted !== [] && in_array((int) $id, $granted, true)) {
                return true;
            }
        }
        return false;
    }
}
