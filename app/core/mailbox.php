<?php
/** Secure mailbox credential storage helpers (delegates to shared app crypto). */
function encryptMailboxSecret(string $plain): string
{
    return encryptAppSecret($plain);
}

function decryptMailboxSecret(string $encoded): string
{
    return decryptAppSecret($encoded);
}
