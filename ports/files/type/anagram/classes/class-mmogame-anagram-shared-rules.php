<?php
/** Portable rules extracted from the reviewed live Moodle Anagram source.
 * WordPress owns storage, identities, request validation and case policy.
 */
defined( 'ABSPATH' ) || exit;
final class MmoGame_Anagram_Shared_Rules {
    public const MODES = ['splitrace'=>[2,8],'splitcoop'=>[2,8],'splitrelay'=>[2,8],'unanimity'=>[2,8],'majority'=>[2,8],'splitteamrace'=>[4,8]];
    public static function threshold(string $mode,int $size): int {
        return match ($mode) { 'majority' => intdiv($size, 2) + 1, 'unanimity' => $size, default => throw new InvalidArgumentException('Unknown vote mode') };
    }
    public static function members(int $size, int $side, int $sides): array {
        return range($side, $size - 1, $sides);
    }

    public static function owners(stdClass $board, int $side, int $sides): array {
        $seats = self::members($board->size, $side, $sides);
        $letters = preg_grep('/\p{L}/u', $board->letters);
        $tiles = $letters + $board->letters;
        $owners = [];
        $start = $board->number - 1;
        foreach ($tiles as $tile => $letter) {
            $owners[$tile] = $seats[$start++ % count($seats)];
        }
        ksort($owners);
        return $owners;
    }

    public static function apply_action(stdClass $board, array $owners, array $move): void {
        $seat = $move['slot'];
        $tile = $move['tile'];
        $action = $move['action'];
        if ($action === 'pick') {
            if (($owners[$tile] ?? null) !== $seat || in_array($tile, $board->order, true)) {
                throw new \InvalidArgumentException('This seat cannot use that tile');
            }
            $board->order[] = $tile;
            $board->votes = [];
            return;
        }
        if ($tile !== -1) {
            throw new \InvalidArgumentException('Only a pick accepts a tile');
        }
        if ($action === 'undo') {
            foreach (array_reverse($board->order, true) as $index => $placed) {
                if ($owners[$placed] === $seat) {
                    array_splice($board->order, $index, 1);
                    $board->votes = [];
                    return;
                }
            }
        }
        $vote = array_search($seat, $board->votes, true);
        if ($action === 'vote' && $vote === false) {
            $board->votes[] = $seat;
            return;
        }
        if ($action === 'unvote' && $vote !== false) {
            array_splice($board->votes, $vote, 1);
            return;
        }
        throw new \InvalidArgumentException('Invalid cooperative action');
    }

    public static function resolve_votes(stdClass $board, array $answers, string $mode): void {
        $choices = [];
        foreach ($board->votes as $order) {
            $answer = $order ? MmoGame_Anagram_Shared_Puzzle::assemble($board->letters, $order) : '';
            $choices[] = MmoGame_Anagram_Shared_Puzzle::fold($answer);
        }
        // The empty string is a pass and counts as a proposal. All seats have now voted.
        $counts = array_count_values($choices);
        $support = max($counts);
        if ($support < self::threshold($mode,$board->size)) {
            $board->round++;
            $board->previous = $board->votes;
            $board->votes = array_fill(0, $board->size, null);
            return;
        }

        // Only one proposal can reach a strict majority. Keep the first matching seat's original spelling.
        $winner = array_search($support, $counts, true);
        $seat = array_search((string)$winner, $choices, true);
        $order = $board->votes[$seat];
        $board->support = $support;
        $board->answer = $order ? MmoGame_Anagram_Shared_Puzzle::assemble($board->letters, $order) : '';
        $board->result = !$order ? 'skipped' : (MmoGame_Anagram_Shared_Puzzle::matches($answers,false,$board->answer) ? 'correct' : 'wrong');
        $board->votes = [];
        $board->previous = [];
    }

    public static function score_word(stdClass $board, array $answers): bool {
        $correct = [];
        foreach ($board->teams as $side => $team) {
            $team->result = 'raceskip';
            if (count($team->order) === count($board->letters)) {
                $team->answer = MmoGame_Anagram_Shared_Puzzle::assemble($board->letters, $team->order);
                $team->result = 'racewrong';
                if (MmoGame_Anagram_Shared_Puzzle::matches($answers,false,$team->answer)) {
                    $correct[$side] = $team->finish;
                }
            }
            $team->order = [];
            $team->votes = [];
        }
        if (!$correct) {
            return false;
        }
        $earliest = min($correct);
        $tie = count(array_keys($correct, $earliest, true)) > 1;
        foreach ($correct as $side => $batch) {
            $team = $board->teams[$side];
            $team->score += $batch === $earliest ? 2 : 1;
            $team->result = $batch === $earliest ? ($tie ? 'racetie' : 'racefirst') : 'correct';
        }
        return true;
    }
}
