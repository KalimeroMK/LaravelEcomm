<?php

declare(strict_types=1);

namespace Modules\Billing\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Finds payments by reading a Nano node. Holds no keys and never sends funds.
 */
class NanoNode
{
    private const int HISTORY_PAGE = 100;

    private const int HISTORY_MAX_PAGES = 20;

    /** Allowed difference between the shop's clock and the node's, in seconds. */
    private const int CLOCK_SKEW = 300;

    /**
     * Fails when the node is unreachable or does not accept the account, e.g. on a mistyped address.
     */
    public function assertAccount(string $account): void
    {
        $this->call(['action' => 'receivable', 'account' => $account, 'count' => '1']);
    }

    /**
     * The hash of a confirmed send of exactly $amountRaw to $account made after $since, or null.
     */
    public function findPayment(string $account, string $amountRaw, CarbonInterface $since): ?string
    {
        $earliest = $since->getTimestamp() - self::CLOCK_SKEW;

        foreach ($this->receivable($account, $amountRaw) as $hash) {
            if ($this->isPayment($hash, $account, $amountRaw, $earliest)) {
                return mb_strtoupper($hash);
            }
        }

        // The shop's wallet may have received the payment already; it is then only in the account's history.
        foreach ($this->received($account, $amountRaw, $earliest) as $receiveHash) {
            $hash = (string) ($this->block($receiveHash)['contents']['link'] ?? '');

            if ($this->isPayment($hash, $account, $amountRaw, $earliest)) {
                return mb_strtoupper($hash);
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function receivable(string $account, string $amountRaw): array
    {
        // No count: a backlog of other payments must not hide this one.
        $blocks = $this->call([
            'action' => 'receivable',
            'account' => $account,
            'threshold' => $amountRaw,
            'include_only_confirmed' => 'true',
        ])['blocks'] ?? null;

        // An empty result is "" instead of an object.
        return is_array($blocks) ? array_map(strval(...), array_keys($blocks, $amountRaw, true)) : [];
    }

    /**
     * @return array<int, string>
     */
    private function received(string $account, string $amountRaw, int $earliest): array
    {
        $found = [];
        $head = null;

        for ($page = 0; $page < self::HISTORY_MAX_PAGES; $page++) {
            $result = $this->call(array_filter([
                'action' => 'account_history',
                'account' => $account,
                'count' => (string) self::HISTORY_PAGE,
                'head' => $head,
            ]));
            $entries = is_array($result['history'] ?? null) ? $result['history'] : [];

            foreach ($entries as $entry) {
                if ((int) ($entry['local_timestamp'] ?? 0) < $earliest) {
                    return $found;
                }

                if (($entry['type'] ?? null) === 'receive' && ($entry['amount'] ?? null) === $amountRaw) {
                    $found[] = (string) $entry['hash'];
                }
            }

            $head = $result['previous'] ?? null;

            if ($entries === [] || ! $head) {
                return $found;
            }
        }

        return $found;
    }

    private function isPayment(string $hash, string $account, string $amountRaw, int $earliest): bool
    {
        if (preg_match('/^[0-9A-F]{64}$/Di', $hash) !== 1) {
            return false;
        }

        $block = $this->block($hash);

        return ($block['confirmed'] ?? null) === 'true'
            && ($block['subtype'] ?? null) === 'send'
            && ($block['amount'] ?? null) === $amountRaw
            && $this->sameAccount((string) ($block['contents']['link_as_account'] ?? ''), $account)
            && (int) ($block['local_timestamp'] ?? 0) >= $earliest;
    }

    /**
     * @return array<string, mixed>
     */
    private function block(string $hash): array
    {
        return $this->call(['action' => 'block_info', 'json_block' => 'true', 'hash' => $hash]);
    }

    /** xrb_ is the old prefix of the same account. */
    private function sameAccount(string $a, string $b): bool
    {
        return preg_replace('/^xrb_/', 'nano_', $a) === preg_replace('/^xrb_/', 'nano_', $b);
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, mixed>
     */
    private function call(array $payload): array
    {
        $body = Http::timeout(10)->acceptJson()->post((string) config('nano.rpc_url'), $payload)->throw()->json();

        if (! is_array($body)) {
            throw new RuntimeException('The Nano node did not answer with a JSON object.');
        }

        if (isset($body['error'])) {
            throw new RuntimeException('Nano node error: '.json_encode($body['error']));
        }

        return $body;
    }
}
