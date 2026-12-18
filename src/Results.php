<?php
declare(strict_types=1);

namespace App;

/** Scores, the leaderboard and the fun facts for a game. */
final class Results
{
    /**
     * @return array{
     *   items: list<array>, people: list<array>, matrix: array<int, array<int, float>>,
     *   facts: array, criteria: list<array>
     * }
     */
    public static function compute(array $game, ?array $onlyItemIds = null): array
    {
        $db = App::db();
        $gid = (int) $game['id'];
        $criteria = Games::criteria($gid);
        $weights = [];
        foreach ($criteria as $c) {
            $weights[(int) $c['id']] = max(0.0, (float) $c['weight']);
        }
        $items = Games::items($gid, true);
        $people = Games::participants($gid);

        // raw[item][person][criterion] = value
        $raw = [];
        foreach ($db->all('SELECT r.* FROM ratings r JOIN items i ON i.id = r.item_id WHERE i.game_id = ?', [$gid]) as $r) {
            $raw[(int) $r['item_id']][(int) $r['participant_id']][(int) $r['criterion_id']] = (float) $r['value'];
        }

        // One number per person per item: the weighted average of their criteria.
        $matrix = [];
        foreach ($raw as $iid => $byPerson) {
            foreach ($byPerson as $pid => $byCrit) {
                $sum = 0.0;
                $w = 0.0;
                foreach ($byCrit as $cid => $v) {
                    $cw = $weights[$cid] ?? 0.0;
                    $sum += $v * $cw;
                    $w += $cw;
                }
                if ($w > 0) {
                    $matrix[$iid][$pid] = $sum / $w;
                }
            }
        }

        $method = (string) $game['result_method'];
        $out = [];
        foreach ($items as $item) {
            $iid = (int) $item['id'];
            if ($onlyItemIds !== null && !in_array($iid, $onlyItemIds, true)) {
                continue;
            }
            $scores = array_values($matrix[$iid] ?? []);
            $perCrit = [];
            foreach ($criteria as $c) {
                $vals = [];
                foreach ($raw[$iid] ?? [] as $byCrit) {
                    if (isset($byCrit[(int) $c['id']])) {
                        $vals[] = $byCrit[(int) $c['id']];
                    }
                }
                $perCrit[(int) $c['id']] = $vals ? array_sum($vals) / count($vals) : null;
            }
            $item['votes'] = count($scores);
            $item['score'] = $scores ? match ($method) {
                'median' => self::median($scores),
                'total'  => array_sum($scores),
                default  => array_sum($scores) / count($scores),
            } : null;
            $item['average'] = $scores ? array_sum($scores) / count($scores) : null;
            $item['spread'] = count($scores) >= 2 ? self::stddev($scores) : null;
            $item['min'] = $scores ? min($scores) : null;
            $item['max'] = $scores ? max($scores) : null;
            $item['per_criterion'] = $perCrit;
            $out[] = $item;
        }

        // Rank: best first; items nobody rated last. Equal scores share a place.
        usort($out, static function ($a, $b) {
            if ($a['score'] === null || $b['score'] === null) {
                return ($a['score'] === null) <=> ($b['score'] === null);
            }
            return [$b['score'], $b['average'] ?? 0] <=> [$a['score'], $a['average'] ?? 0];
        });
        $rank = 0;
        $prev = null;
        foreach ($out as $i => &$item) {
            if ($item['score'] === null) {
                $item['rank'] = null;
                continue;
            }
            $key = round($item['score'], 4);
            if ($prev !== $key) {
                $rank = $i + 1;
                $prev = $key;
            }
            $item['rank'] = $rank;
        }
        unset($item);

        // People: how generous they were, and their favourite.
        $byItem = [];
        foreach ($out as $item) {
            $byItem[(int) $item['id']] = $item;
        }
        foreach ($people as &$p) {
            $pid = (int) $p['id'];
            $given = [];
            $diffs = [];
            $fav = null;
            foreach ($matrix as $iid => $byPerson) {
                if (!isset($byPerson[$pid]) || !isset($byItem[$iid])) {
                    continue;
                }
                $v = $byPerson[$pid];
                $given[] = $v;
                if ($byItem[$iid]['average'] !== null && $byItem[$iid]['votes'] >= 2) {
                    $diffs[] = abs($v - $byItem[$iid]['average']);
                }
                if ($fav === null || $v > $fav[1]) {
                    $fav = [$iid, $v];
                }
            }
            $p['count'] = count($given);
            $p['given_avg'] = $given ? array_sum($given) / count($given) : null;
            $p['favourite'] = $fav ? $byItem[$fav[0]] : null;
            $p['favourite_score'] = $fav[1] ?? null;
            $p['off_by'] = $diffs ? array_sum($diffs) / count($diffs) : null;
        }
        unset($p);

        return [
            'items'    => $out,
            'people'   => $people,
            'matrix'   => $matrix,
            'raw'      => $raw,
            'criteria' => $criteria,
            'facts'    => self::facts($out, $people, $matrix),
        ];
    }

    private static function facts(array $items, array $people, array $matrix): array
    {
        $facts = [];
        $rated = array_values(array_filter($people, static fn ($p) => $p['count'] >= 2));
        if (count($rated) >= 2) {
            usort($rated, static fn ($a, $b) => $b['given_avg'] <=> $a['given_avg']);
            $facts['generous'] = $rated[0];
            $facts['strict'] = end($rated);
            $withDiff = array_values(array_filter($rated, static fn ($p) => $p['off_by'] !== null));
            if (count($withDiff) >= 2) {
                usort($withDiff, static fn ($a, $b) => $a['off_by'] <=> $b['off_by']);
                $facts['in_tune'] = $withDiff[0];
                $facts['rebel'] = end($withDiff);
            }
        }
        $spread = array_values(array_filter($items, static fn ($i) => $i['spread'] !== null && $i['votes'] >= 3));
        if (count($spread) >= 2) {
            usort($spread, static fn ($a, $b) => $b['spread'] <=> $a['spread']);
            $facts['divisive'] = $spread[0];
            $facts['unanimous'] = end($spread);
        }
        // Taste twins: the two people whose scores are closest, over at least two shared items.
        $best = null;
        $n = count($people);
        for ($a = 0; $a < $n; $a++) {
            for ($b = $a + 1; $b < $n; $b++) {
                $pa = (int) $people[$a]['id'];
                $pb = (int) $people[$b]['id'];
                $d = [];
                foreach ($matrix as $byPerson) {
                    if (isset($byPerson[$pa], $byPerson[$pb])) {
                        $d[] = abs($byPerson[$pa] - $byPerson[$pb]);
                    }
                }
                if (count($d) >= 2) {
                    $avg = array_sum($d) / count($d);
                    if ($best === null || $avg < $best[2]) {
                        $best = [$people[$a], $people[$b], $avg];
                    }
                }
            }
        }
        if ($best !== null && $n >= 3) {
            $facts['twins'] = $best;
        }
        return $facts;
    }

    public static function median(array $v): float
    {
        sort($v);
        $n = count($v);
        return $n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    }

    public static function stddev(array $v): float
    {
        $m = array_sum($v) / count($v);
        return sqrt(array_sum(array_map(static fn ($x) => ($x - $m) ** 2, $v)) / count($v));
    }

    /** Results as CSV (opens in Excel): one row per item, one column per person. */
    public static function csv(array $game): string
    {
        $r = self::compute($game);
        $scale = $game['scale_def'];
        $rows = [];
        $head = [t('results.rank'), t('results.item'), t('results.score')];
        foreach ($r['people'] as $p) {
            $head[] = $p['name'];
        }
        $rows[] = $head;
        foreach ($r['items'] as $item) {
            $row = [$item['rank'] ?? '', Games::itemTitle($game, $item, true), $item['score'] === null ? '' : round($item['score'], 2)];
            foreach ($r['people'] as $p) {
                $v = $r['matrix'][(int) $item['id']][(int) $p['id']] ?? null;
                $row[] = $v === null ? '' : round($v, 2);
            }
            $rows[] = $row;
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($fh, $row, ';', '"', '\\');
        }
        rewind($fh);
        return (string) stream_get_contents($fh);
    }
}
