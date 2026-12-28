<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace plagiarism_pcx;

/**
 * Free checks, used while the site is not connected to an account with an active plan: the first words of a
 * submission, all four checks, scores only (no report in the app). No account or payment.
 *
 * A running free check keeps its token and run ids as JSON in the row's results column; they are
 * replaced by the scores when it is done. A check the API is too busy to start waits in the row
 * as an empty run id and is started by a later refresh.
 *
 * @package    plagiarism_pcx
 * @copyright  2026 Plagiarism Checker X
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class trial {
    /** @var int Words checked for free per submission. */
    public const WORD_LIMIT = 250;

    /** @var string Marks a free check in the scanid column. */
    public const PREFIX = 'trial-';

    /**
     * Whether a saved check was a free one.
     *
     * @param \stdClass $row
     * @return bool
     */
    public static function is_trial(\stdClass $row): bool {
        return strpos((string) $row->scanid, self::PREFIX) === 0;
    }

    /**
     * Number of words in a text.
     *
     * @param string $text
     * @return int
     */
    public static function count_words(string $text): int {
        return (int) preg_match_all('~\S+~u', $text);
    }

    /**
     * The text cut after a number of words, keeping its spacing.
     *
     * @param string $text
     * @param int $limit
     * @return string
     */
    public static function first_words(string $text, int $limit = self::WORD_LIMIT): string {
        $text = trim($text);
        if (preg_match_all('~\S+~u', $text, $m, PREG_OFFSET_CAPTURE) <= $limit) {
            return $text;
        }
        [$word, $offset] = $m[0][$limit - 1];
        return substr($text, 0, $offset + strlen($word));
    }

    /**
     * Start a free check.
     *
     * @param string $text
     * @param string[] $modules
     * @return array{error:string, scanid:string, state:array}
     */
    public static function start(string $text, array $modules): array {
        $content = self::first_words($text);
        $first = array_shift($modules);
        $send = function (string $content) use ($first): array {
            return api::trial('POST', '/trial/scan', '', [
                'content' => $content,
                'module_key' => $first,
                'token' => null,
                'turnstile_token' => null,
                'document_uuid' => null,
            ]);
        };
        $res = $send($content);
        // The API counts words a little differently: if it finds the text too long, send a bit less.
        if (
            $res['status'] === 422 && preg_match('~limit|cap~i', api::message($res))
                && self::count_words($content) > 50
        ) {
            $content = self::first_words($content, (int) floor(self::count_words($content) * 0.9));
            $res = $send($content);
        }
        $data = (array) ($res['body']['data'] ?? []);
        if ($res['status'] >= 300 || empty($data['token']) || empty($data['document']['uuid']) || empty($data['run']['uuid'])) {
            return ['error' => self::message($res), 'scanid' => '', 'state' => []];
        }

        $state = [
            'token' => (string) $data['token'],
            'runs' => [$first => (string) $data['run']['uuid']],
            'done' => [],
            'words' => self::count_words($content),
            'total' => self::count_words($text),
        ];
        foreach ($modules as $module) {
            $state['runs'][$module] = '';
        }
        return [
            'error' => '',
            'scanid' => self::PREFIX . $data['document']['uuid'],
            'state' => self::start_waiting($state),
        ];
    }

    /**
     * Start the checks that are still waiting, until the API asks to slow down.
     *
     * @param array $state
     * @return array
     */
    private static function start_waiting(array $state): array {
        foreach ($state['runs'] as $module => $uuid) {
            if ($uuid !== '') {
                continue;
            }
            $res = api::trial('POST', '/trial/runs', $state['token'], ['module_key' => $module]);
            $uuid = (string) ($res['body']['data']['uuid'] ?? '');
            if ($res['status'] < 300 && $uuid !== '') {
                $state['runs'][$module] = $uuid;
            } else if (self::is_temporary($res)) {
                break;
            } else {
                unset($state['runs'][$module]);
                $state['done'][$module] = ['failed' => true, 'message' => self::message($res)];
            }
        }
        return $state;
    }

    /**
     * Ask the API how a free check is doing.
     *
     * @param array $state As saved in the row.
     * @return array The new state; finished when 'runs' is empty.
     */
    public static function refresh(array $state): array {
        $state = self::start_waiting($state);
        foreach ($state['runs'] as $module => $uuid) {
            if ($uuid === '') {
                continue;
            }
            $res = api::trial('GET', '/trial/runs/' . rawurlencode($uuid), $state['token']);
            if (self::is_temporary($res)) {
                break;
            }
            $run = (array) ($res['body']['data'] ?? []);
            $status = $res['status'] === 200 ? (string) ($run['status'] ?? '') : 'failed';
            if ($status === 'completed') {
                $state['done'][$module] = self::summarise($module, (array) ($run['preview'] ?? []));
            } else if ($status === 'failed') {
                $message = (string) ($run['error_message'] ?? '');
                $state['done'][$module] = ['failed' => true, 'message' => $message !== '' ? $message : self::message($res)];
            } else {
                continue;
            }
            unset($state['runs'][$module]);
        }
        return $state;
    }

    /**
     * The numbers shown next to a submission, in the same shape as an account's check.
     *
     * @param string $module
     * @param array $p The API's preview.
     * @return array
     */
    private static function summarise(string $module, array $p): array {
        switch ($module) {
            case 'plagiarism':
                return ['similarity' => (float) ($p['similarity'] ?? 0), 'findings' => (int) ($p['sources_count'] ?? 0)];
            case 'ai_detection':
                if (!empty($p['refusal'])) {
                    return ['refusal' => is_string($p['refusal']) ? $p['refusal'] : ''];
                }
                $score = $p['likely_ai_share'] ?? $p['ai_likelihood'] ?? null;
                return [
                    'score' => $score === null ? null : (int) round($score),
                    'likely' => (float) ($p['likely_ai_share'] ?? 0),
                    'band' => (string) ($p['risk_band'] ?? ''),
                ];
            case 'readability':
                return [
                    'ease' => isset($p['reading_ease']) ? max(0, min(100, (int) round($p['reading_ease']))) : null,
                    'issues' => 0,
                ];
            default:
                return ['issues' => (int) ($p['findings_count'] ?? 0)];
        }
    }

    /**
     * Whether a refusal is worth trying again shortly (the day's free checks being used up is not).
     *
     * @param array $res
     * @return bool
     */
    private static function is_temporary(array $res): bool {
        return $res['status'] >= 500 || ($res['status'] === 429 && !self::is_used_up($res));
    }

    /**
     * Whether the day's free checks are used up.
     *
     * @param array $res
     * @return bool
     */
    private static function is_used_up(array $res): bool {
        return $res['status'] === 429 && (bool) preg_match('~capacity~i', api::message($res));
    }

    /**
     * The message to show for a refusal.
     *
     * @param array $res
     * @return string
     */
    private static function message(array $res): string {
        if ($res['status'] === 429) {
            return get_string(self::is_used_up($res) ? 'error_trialusedup' : 'error_trialbusy', 'plagiarism_pcx');
        }
        return api::message($res);
    }
}
