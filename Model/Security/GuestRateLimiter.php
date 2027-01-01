<?php
/**
 * Copyright © Magenx. All rights reserved.
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace Magenx\RmaGraphQl\Model\Security;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Psr\Log\LoggerInterface;

/**
 * Server-side limit for the public return operations (API PRD NFR-SEC2): guest proof
 * (order number + email) and the withdrawal declaration. The storefront's bot check
 * sits in front, but the GraphQL endpoint can be reached without it.
 *
 * Counts per client address, per email and per order number in fixed one-minute
 * windows, in the application cache. Email and order number hold whatever address
 * a script claims to have: neither half of a proof can be guessed quickly. The counter is not atomic; under a burst a few extra calls
 * may pass, which is acceptable for an abuse limit.
 */
class GuestRateLimiter
{
    /**
     * Calls allowed per client, per email and per order number in one window
     * (API PRD NFR-SEC2, TBC).
     */
    public const LIMIT = 10;

    /**
     * Calls allowed per address that may stand for every visitor at once, such as
     * the storefront's. At LIMIT one visitor could lock out all the others.
     */
    public const SHARED_LIMIT = 100;

    private const WINDOW_SECONDS = 60;
    private const KEY_PREFIX = 'magenx_rma_rl_';

    /**
     * @param CacheInterface $cache
     * @param ClientAddress $clientAddress
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly ClientAddress $clientAddress,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Counts one call and refuses it once the client, the email or the order number is over the limit.
     *
     * @param string $operation
     * @param string $email
     * @param string $orderNumber
     * @return void
     * @throws GraphQlInputException
     */
    public function assertAllowed(string $operation, string $email, string $orderNumber): void
    {
        $window = intdiv(time(), self::WINDOW_SECONDS);
        $subjects = [
            'ip' => (string)$this->clientAddress->getRemoteAddress(),
            'email' => strtolower(trim($email)),
            'order' => strtolower(trim($orderNumber)),
        ];
        $addressLimit = $this->clientAddress->isSingleVisitor() ? self::LIMIT : self::SHARED_LIMIT;

        $over = false;
        foreach ($subjects as $kind => $subject) {
            if ($subject === '') {
                continue;
            }
            $key = self::KEY_PREFIX . sha1($operation . '|' . $kind . '|' . $subject . '|' . $window);
            $count = (int)$this->cache->load($key) + 1;
            $this->cache->save((string)$count, $key, [], self::WINDOW_SECONDS * 2);
            $over = $over || $count > ($kind === 'ip' ? $addressLimit : self::LIMIT);
        }

        if ($over) {
            // Count only: no address, email or order number in the log (API PRD NFR-O1).
            $this->logger->info('RMA: public operation rate limit hit', ['operation' => $operation]);
            throw new GraphQlInputException(__('Too many attempts. Please try again in a minute.'));
        }
    }

    /**
     * Logs a refused guest proof without the email (API PRD NFR-O1).
     *
     * @param int|null $storeId
     * @return void
     */
    public function recordRefusedProof(?int $storeId): void
    {
        $this->logger->info('RMA: guest proof refused', ['store_id' => $storeId]);
    }
}
