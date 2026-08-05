<?php
declare(strict_types=1);

namespace App\Core;

/**
 * The resolved set of hierarchy nodes a (non-staff) user may see.
 *
 * A user's grants are collected into three id-lists - one per tier. Because
 * every scoped table carries client_id (and site_id / asset_id where relevant),
 * "does this row belong to a node the user was granted?" is a single OR across
 * those columns. Downward inheritance is automatic: a client grant matches every
 * row whose client_id is in the list, regardless of its site or unit.
 *
 * A NULL AccessScope (see Auth::accessScope) means "staff - no restriction".
 * An AccessScope with all three lists empty denies everything (a client user
 * with no grants sees nothing, rather than failing open).
 */
final class AccessScope
{
    /**
     * @param int[] $clientIds granted whole-client nodes
     * @param int[] $siteIds   granted site nodes
     * @param int[] $unitIds   granted unit/asset nodes
     */
    public function __construct(
        public readonly array $clientIds = [],
        public readonly array $siteIds = [],
        public readonly array $unitIds = []
    ) {}

    public function isEmpty(): bool
    {
        return $this->clientIds === [] && $this->siteIds === [] && $this->unitIds === [];
    }

    /**
     * Build an SQL predicate that is TRUE when a row is in scope.
     *
     * Pass the column expressions for each tier as they appear in the query
     * (e.g. 's.client_id', 's.site_id', 's.asset_id'). Pass null for a tier the
     * query cannot express, and grants of that tier are simply not applied.
     *
     * Returns [sqlFragment, params]. The fragment is always parenthesised and
     * safe to AND into a WHERE. An empty scope yields '0' (matches nothing).
     *
     * @return array{0:string,1:array<int,int>}
     */
    public function predicate(string $clientCol, ?string $siteCol, ?string $unitCol): array
    {
        $parts  = [];
        $params = [];

        if ($this->clientIds !== []) {
            $parts[] = $clientCol . ' IN (' . self::placeholders($this->clientIds) . ')';
            array_push($params, ...$this->clientIds);
        }
        if ($siteCol !== null && $this->siteIds !== []) {
            $parts[] = $siteCol . ' IN (' . self::placeholders($this->siteIds) . ')';
            array_push($params, ...$this->siteIds);
        }
        if ($unitCol !== null && $this->unitIds !== []) {
            $parts[] = $unitCol . ' IN (' . self::placeholders($this->unitIds) . ')';
            array_push($params, ...$this->unitIds);
        }

        if ($parts === []) {
            return ['0', []];
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    private static function placeholders(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
