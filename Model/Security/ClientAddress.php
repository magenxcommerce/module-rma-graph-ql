<?php
/**
 * Copyright © Magenx. All rights reserved.
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace Magenx\RmaGraphQl\Model\Security;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;

/**
 * The visitor's address, read from a header only when the store names its
 * trusted proxies.
 *
 * Since 2.4.9 Magento reads X-Forwarded-For by default and, while no trusted
 * proxies are configured, believes its first entry, which the visitor can write
 * freely. The arguments below are inherited from the store's di.xml settings of
 * RemoteAddress, so `trustedProxies` is set once for all of Magento. Without it
 * this is REMOTE_ADDR, which may be the storefront or a proxy: one address for
 * every visitor.
 */
class ClientAddress extends RemoteAddress
{
    /**
     * @var bool
     */
    private readonly bool $single;

    /**
     * @param RequestInterface $httpRequest
     * @param string[] $alternativeHeaders
     * @param string[]|null $trustedProxies
     */
    public function __construct(
        RequestInterface $httpRequest,
        array $alternativeHeaders = [],
        ?array $trustedProxies = null
    ) {
        $this->single = $trustedProxies !== null && $trustedProxies !== [];
        parent::__construct(
            $httpRequest,
            $this->single ? $alternativeHeaders : [],
            $this->single ? $trustedProxies : null
        );
    }

    /**
     * Whether the address is known to belong to one visitor.
     *
     * @return bool
     */
    public function isSingleVisitor(): bool
    {
        return $this->single;
    }
}
