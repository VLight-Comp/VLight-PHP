<?php

namespace VLight\AI\Contracts;

use VLight\AI\Response;

interface ProviderInterface
{
    /**
     * Get the name of the AI provider.
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Get the API key for the AI provider.
     *
     * @return string
     */
    public function getApiKey(): string;

    /**
     * Get the base URL for the AI provider's API.
     *
     * @return string
     */
    public function getBaseUrl(): string;

    /**
     * Send one request and wait for the complete response.
     *
     * @param array<string,mixed> $payload Request body in the provider's wire format
     *                                     (missing defaults such as model are filled in)
     * @throws \VLight\AI\Exceptions\AIException
     */
    public function send(array $payload): Response;

    /**
     * Send one request as a stream. $onText receives each text fragment as it arrives;
     * the assembled response is returned at the end.
     *
     * @param array<string,mixed> $payload
     * @param callable(string):void|null $onText
     * @throws \VLight\AI\Exceptions\AIException
     */
    public function stream(array $payload, ?callable $onText = null): Response;
}
