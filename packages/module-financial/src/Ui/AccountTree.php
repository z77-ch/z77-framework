<?php
namespace Z77\Module\Financial\Ui;

use Z77\Module\Financial\Entities\Account,
    Z77\Shared\Listing\ListState,
    Z77\Shared\Listing\TreeSearch
;

/**
 * The chart of accounts as a tree for the screen «Kontenplan» (board «Kontenplan», owner
 * 2026-12-09) — built ONCE per answer from `AccountRepository::allInOrder()` (number order, so a
 * group's children come in number order), no query of its own. Presentation only: the parent
 * references are the account's, nothing here writes.
 *
 * What a node IS on the screen («Regel für jede Tiefe», board 4f):
 *
 *   - a top-level GROUP is a CLASS — a tab of its own, and under «Alle» the head of its part;
 *   - a postable account is a LEAF (a row: switch, pencil, number, name);
 *   - a group that holds at least one account — or nothing yet — is a BLOCK: it opens and closes
 *     (chevron, «· 3 Konten», «· leer»);
 *   - a group that holds only groups is a HEADING: always open, it only structures (KMU classes
 *     1 and 2: «10 Umlaufvermögen» over «100 Flüssige Mittel»; in classes 3–9 the main group holds
 *     the accounts and is the block).
 *
 * A parent missing from the set makes its child a root; a cycle in the data is cut.
 */
final class AccountTree
{
    public const LEAF       = 'leaf';
    public const BLOCK      = 'block';
    public const HEADING    = 'heading';
    public const CLASS_HEAD = 'class';

    /** @var array<int, Account> id → account, number order */
    private array $accounts = [];

    /** @var array<int, ?int> id → parent id (null = a root) */
    private array $parents = [];

    /** @var array<int, list<int>> id → child ids, number order */
    private array $children = [];

    /** @var list<int> */
    private array $roots = [];

    /** @param list<Account> $accounts number order (`AccountRepository::allInOrder()`) */
    public function __construct(array $accounts)
    {
        foreach ($accounts as $account) {
            $this->accounts[(int) $account->getId()] = $account;
        }
        foreach ($this->accounts as $id => $account) {
            $parent = $account->getParent()?->getId();
            $parent = $parent !== null && isset($this->accounts[$parent]) && $parent !== $id ? (int) $parent : null;
            $this->parents[$id]  = $parent;
            $this->children[$id] ??= [];
            if ($parent === null) {
                $this->roots[] = $id;
            } else {
                $this->children[$parent][] = $id;
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->accounts === [];
    }

    public function find(int $id): ?Account
    {
        return $this->accounts[$id] ?? null;
    }

    public function account(int $id): Account
    {
        return $this->accounts[$id] ?? throw new \InvalidArgumentException("No account {$id} in the chart");
    }

    /** @return list<int> */
    public function roots(): array
    {
        return $this->roots;
    }

    /** @return list<int> */
    public function children(int $id): array
    {
        return $this->children[$id] ?? [];
    }

    /** @return list<Account> the classes — the top-level GROUPS, in number order: the tabs */
    public function classes(): array
    {
        return array_values(array_map(fn(int $id): Account => $this->accounts[$id],
            array_filter($this->roots, fn(int $id): bool => !$this->accounts[$id]->isPostable())));
    }

    /** @return list<string> the class numbers — the values the tab extra accepts */
    public function classNumbers(): array
    {
        return array_map(static fn(Account $class): string => $class->getNumber(), $this->classes());
    }

    /** The class with $number, or null («Alle», or a number that is no class). */
    public function classByNumber(string $number): ?Account
    {
        foreach ($this->classes() as $class) {
            if ($class->getNumber() === $number) {
                return $class;
            }
        }

        return null;
    }

    /** The node's role on the screen: {@see CLASS_HEAD}, {@see HEADING}, {@see BLOCK} or {@see LEAF}. */
    public function kind(int $id): string
    {
        $account = $this->account($id);
        if ($account->isPostable()) {
            return self::LEAF;
        }
        if ($this->parents[$id] === null) {
            return self::CLASS_HEAD;
        }
        $children = $this->children[$id] ?? [];
        foreach ($children as $child) {
            if ($this->accounts[$child]->isPostable()) {
                return self::BLOCK;
            }
        }

        return $children === [] ? self::BLOCK : self::HEADING;
    }

    /**
     * The GROUPS as the nodes of the window's field «Gruppe» (the shared tree picker, `Z77\Shared`
     * `partials/treePicker` with `name`), tree order. Choosable: every active group and $keep (the
     * group the account already names, kept although it was deactivated since), without $without and
     * what hangs below it — `AccountValidator::validateParent()` refuses those. An inactive group above
     * a choosable one stays in the path (`pick: false`); any other is left out. A node reads like the
     * chart («110 Forderungen»), so number and name are both found.
     *
     * @return list<array{id: int, parent: ?int, name: string, note?: string, pick?: false}>
     */
    public function groupNodes(?int $keep = null, ?int $without = null): array
    {
        $groups = [];   // tree order, the subtree of $without cut
        $stack  = array_reverse($this->roots);
        while ($stack !== []) {
            $id = array_pop($stack);
            if ($id === $without) {
                continue;
            }
            if (!$this->accounts[$id]->isPostable()) {
                $groups[] = $id;
            }
            array_push($stack, ...array_reverse($this->children[$id]));
        }

        $offered = $shown = [];
        foreach ($groups as $id) {
            if ($this->accounts[$id]->isActive() || $id === $keep) {
                $offered[$id] = true;
                for ($above = $id; $above !== null && !isset($shown[$above]); $above = $this->parents[$above]) {
                    $shown[$above] = true;
                }
            }
        }

        $nodes = [];
        foreach ($groups as $id) {
            if (!isset($shown[$id])) {
                continue;
            }
            $node = ['id' => $id, 'parent' => $this->parents[$id], 'name' => $this->accounts[$id]->label()];
            if (!$this->accounts[$id]->isActive()) {
                $node['note'] = 'inaktiv';
            }
            if (!isset($offered[$id])) {
                $node['pick'] = false;
            }
            $nodes[] = $node;
        }

        return $nodes;
    }

    /** How far below its class the node stands (a class 0, its main group 1 …) — the row's weight step. */
    public function level(int $id): int
    {
        $level = 0;
        $seen  = [$id => true];
        for ($p = $this->parents[$id] ?? null; $p !== null && !isset($seen[$p]); $p = $this->parents[$p] ?? null) {
            $seen[$p] = true;
            $level++;
        }

        return $level;
    }

    /** The class $id belongs to (its top ancestor; a class itself). */
    public function classOf(int $id): int
    {
        $top  = $id;
        $seen = [$id => true];
        for ($p = $this->parents[$id] ?? null; $p !== null && !isset($seen[$p]); $p = $this->parents[$p] ?? null) {
            $seen[$p] = true;
            $top      = $p;
        }

        return $top;
    }

    /**
     * The type of a postable account when it differs from its group's (board K11: the row shows
     * the type only there — 6950 «Finanzertrag» is revenue in group 69, an expense group); null
     * for every other row. The KMU classes mix types, so this is information, not an error.
     */
    public function deviatingType(int $id): ?string
    {
        $account = $this->account($id);
        $parent  = $this->parents[$id] ?? null;
        if (!$account->isPostable() || $parent === null) {
            return null;
        }

        return $this->accounts[$parent]->getType() !== $account->getType() ? $account->getType() : null;
    }

    /**
     * The tree under the list's state: the filter «Aktive ▾», the open TAB ($classId: only that
     * class's part; null = «Alle») and the column search «Nr.» (from the front) / «Bezeichnung»
     * (word parts) — both given: both must hit. An unreadable value narrows nothing (it marks its
     * field). Counted: the accounts, not the groups.
     */
    public function search(ListState $state, ?int $classId = null): TreeSearch
    {
        $filter = $state->extra('active');
        $number = $state->parsed('f_number');
        $name   = $state->parsed('f_name');
        $search = $number !== null || ($name !== null && trim((string) $name) !== '');

        $kept = $hits = $countable = [];
        foreach ($this->accounts as $id => $account) {
            $kept[$id] = ($classId === null || $this->classOf($id) === $classId)
                && match ($filter) {
                    'inactive' => !$account->isActive(),
                    'all'      => true,
                    default    => $account->isActive(),
                };
            $countable[$id] = $account->isPostable();
            if ($search) {
                $hits[$id] = ($number === null || TreeSearch::startsWith($account->getNumber(), (string) $number))
                    && ($name === null || trim((string) $name) === '' || TreeSearch::containsWords($account->getName(), (string) $name));
            }
        }

        // Kept open across a reload (owner 2026-12-09): the groups the page sent back, the path to
        // the row just saved — `AccountListing::OPENED` / `REVEAL`, already checked by their pattern.
        $opened = $state->extra(AccountListing::OPENED);
        $reveal = $state->extra(AccountListing::REVEAL);

        return new TreeSearch(
            $this->parents,
            $kept,
            $search ? $hits : null,
            $countable,
            $opened === '' ? [] : array_fill_keys(array_map('intval', explode(',', $opened)), true),
            $reveal === '' ? null : (int) $reveal,
        );
    }
}
