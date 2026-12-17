<?php
declare(strict_types=1);

/**
 * Sign-in with the phone's or computer's own lock (Face ID, Touch ID,
 * fingerprint, Windows Hello) using WebAuthn passkeys.
 *
 * Only the public key is stored. The private key never leaves the device,
 * and the face or fingerprint is checked by the device itself.
 */

// b64urlEncode() and b64urlDecode() come from includes/notifications.php.

function webauthnRpId(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));

    return (string) preg_replace('/:\d+$/', '', $host);
}

function webauthnOrigin(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    return ($https ? 'https://' : 'http://') . $host;
}

/** Minimal CBOR reader: enough for WebAuthn attestation objects and COSE keys. */
final class WebauthnCborReader
{
    private string $data;
    private int $pos = 0;

    public function __construct(string $data, int $offset = 0)
    {
        $this->data = $data;
        $this->pos = $offset;
    }

    public function position(): int
    {
        return $this->pos;
    }

    public function read(): mixed
    {
        $initial = $this->byte();
        $major = $initial >> 5;
        $info = $initial & 0x1f;
        $value = $this->length($info);

        switch ($major) {
            case 0:
                return $value;
            case 1:
                return -1 - $value;
            case 2:
            case 3:
                return $this->take($value);
            case 4:
                $items = [];
                for ($i = 0; $i < $value; $i++) {
                    $items[] = $this->read();
                }
                return $items;
            case 5:
                $map = [];
                for ($i = 0; $i < $value; $i++) {
                    $key = $this->read();
                    $map[is_int($key) ? $key : (string) $key] = $this->read();
                }
                return $map;
            case 7:
                return match ($info) {
                    20 => false,
                    21 => true,
                    22, 23 => null,
                    default => throw new RuntimeException('Unsupported CBOR value.'),
                };
        }

        throw new RuntimeException('Unsupported CBOR type.');
    }

    private function length(int $info): int
    {
        if ($info < 24) {
            return $info;
        }

        $size = match ($info) {
            24 => 1,
            25 => 2,
            26 => 4,
            27 => 8,
            default => throw new RuntimeException('Unsupported CBOR length.'),
        };
        $value = 0;
        foreach (str_split($this->take($size)) as $char) {
            $value = ($value << 8) | ord($char);
        }

        return $value;
    }

    private function byte(): int
    {
        return ord($this->take(1));
    }

    private function take(int $count): string
    {
        if ($count < 0 || $this->pos + $count > strlen($this->data)) {
            throw new RuntimeException('CBOR data ended early.');
        }

        $chunk = substr($this->data, $this->pos, $count);
        $this->pos += $count;

        return $chunk;
    }
}

function webauthnDerLength(int $length): string
{
    if ($length < 0x80) {
        return chr($length);
    }

    $bytes = ltrim(pack('N', $length), "\0");

    return chr(0x80 | strlen($bytes)) . $bytes;
}

function webauthnDerInteger(string $bytes): string
{
    $bytes = ltrim($bytes, "\0");
    if ($bytes === '' || (ord($bytes[0]) & 0x80)) {
        $bytes = "\0" . $bytes;
    }

    return "\x02" . webauthnDerLength(strlen($bytes)) . $bytes;
}

/** Turn a COSE public key into a PEM key that openssl understands. */
function coseKeyToPem(array $cose): array
{
    $kty = $cose[1] ?? null;
    $alg = $cose[3] ?? null;

    if ($kty === 2 && $alg === -7 && ($cose[-1] ?? null) === 1) {
        $x = (string) ($cose[-2] ?? '');
        $y = (string) ($cose[-3] ?? '');
        if (strlen($x) !== 32 || strlen($y) !== 32) {
            throw new RuntimeException('Bad key.');
        }
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
    } elseif ($kty === 3 && $alg === -257) {
        $n = (string) ($cose[-1] ?? '');
        $e = (string) ($cose[-2] ?? '');
        if ($n === '' || $e === '') {
            throw new RuntimeException('Bad key.');
        }
        $rsaKey = webauthnDerInteger($n) . webauthnDerInteger($e);
        $rsaKey = "\x30" . webauthnDerLength(strlen($rsaKey)) . $rsaKey;
        $bitString = "\x03" . webauthnDerLength(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        $body = $algorithm . $bitString;
        $der = "\x30" . webauthnDerLength(strlen($body)) . $body;
    } else {
        throw new RuntimeException('This device uses a key type the app does not support.');
    }

    return [
        'pem' => "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n",
        'alg' => $alg,
    ];
}

function webauthnCheckClientData(string $clientDataJson, string $type, string $challenge): void
{
    $clientData = json_decode($clientDataJson, true);

    if (!is_array($clientData)) {
        throw new RuntimeException('Bad response.');
    }

    if (($clientData['type'] ?? '') !== $type) {
        throw new RuntimeException('Bad response type.');
    }

    if ($challenge === '' || !hash_equals($challenge, (string) ($clientData['challenge'] ?? ''))) {
        throw new RuntimeException('This request expired. Please try again.');
    }

    if (($clientData['origin'] ?? '') !== webauthnOrigin()) {
        throw new RuntimeException('Bad origin.');
    }
}

/** Reads the parts of authenticator data that matter here. */
function webauthnParseAuthData(string $authData): array
{
    if (strlen($authData) < 37) {
        throw new RuntimeException('Bad authenticator data.');
    }

    if (!hash_equals(hash('sha256', webauthnRpId(), true), substr($authData, 0, 32))) {
        throw new RuntimeException('This sign-in belongs to another site.');
    }

    $flags = ord($authData[32]);
    $result = [
        'userPresent' => (bool) ($flags & 0x01),
        'userVerified' => (bool) ($flags & 0x04),
        'signCount' => unpack('N', substr($authData, 33, 4))[1],
        'credentialId' => '',
        'publicKey' => null,
    ];

    if ($flags & 0x40) {
        $credentialIdLength = unpack('n', substr($authData, 53, 2))[1];
        $result['credentialId'] = substr($authData, 55, $credentialIdLength);
        $reader = new WebauthnCborReader($authData, 55 + $credentialIdLength);
        $result['publicKey'] = $reader->read();
    }

    return $result;
}

function webauthnNewChallenge(string $purpose): string
{
    $challenge = b64urlEncode(random_bytes(32));
    $_SESSION['webauthn_' . $purpose] = ['challenge' => $challenge, 'expires' => time() + 300];

    return $challenge;
}

function webauthnTakeChallenge(string $purpose): string
{
    $stored = $_SESSION['webauthn_' . $purpose] ?? null;
    unset($_SESSION['webauthn_' . $purpose]);

    if (!is_array($stored) || (int) ($stored['expires'] ?? 0) < time()) {
        return '';
    }

    return (string) ($stored['challenge'] ?? '');
}

function webauthnRegistrationOptions(int $userId, string $name, string $email): array
{
    $existing = db()->prepare('SELECT credential_id FROM webauthn_credentials WHERE user_id = :user_id');
    $existing->execute(['user_id' => $userId]);

    return [
        'challenge' => webauthnNewChallenge('register'),
        'rp' => ['name' => appName(), 'id' => webauthnRpId()],
        'user' => [
            'id' => b64urlEncode('et-user-' . $userId),
            'name' => $email,
            'displayName' => $name !== '' ? $name : $email,
        ],
        'pubKeyCredParams' => [
            ['type' => 'public-key', 'alg' => -7],
            ['type' => 'public-key', 'alg' => -257],
        ],
        'authenticatorSelection' => [
            'authenticatorAttachment' => 'platform',
            'residentKey' => 'required',
            'requireResidentKey' => true,
            'userVerification' => 'required',
        ],
        'attestation' => 'none',
        'timeout' => 60000,
        'excludeCredentials' => array_map(
            static fn (array $row): array => ['type' => 'public-key', 'id' => (string) $row['credential_id']],
            $existing->fetchAll()
        ),
    ];
}

function webauthnFinishRegistration(int $userId, array $input): void
{
    $challenge = webauthnTakeChallenge('register');
    $clientDataJson = b64urlDecode((string) ($input['clientDataJSON'] ?? ''));
    $attestationObject = b64urlDecode((string) ($input['attestationObject'] ?? ''));

    webauthnCheckClientData($clientDataJson, 'webauthn.create', $challenge);

    $attestation = (new WebauthnCborReader($attestationObject))->read();
    if (!is_array($attestation) || !isset($attestation['authData'])) {
        throw new RuntimeException('Bad response.');
    }

    $auth = webauthnParseAuthData((string) $attestation['authData']);
    if (!$auth['userPresent'] || !$auth['userVerified'] || $auth['credentialId'] === '' || !is_array($auth['publicKey'])) {
        throw new RuntimeException('Your device did not confirm it was you.');
    }

    $key = coseKeyToPem($auth['publicKey']);
    $label = trim(mb_substr((string) ($input['label'] ?? ''), 0, 100));

    $insert = db()->prepare(
        'INSERT INTO webauthn_credentials (user_id, credential_id, public_key, sign_count, label)
         VALUES (:user_id, :credential_id, :public_key, :sign_count, :label)'
    );
    $insert->execute([
        'user_id' => $userId,
        'credential_id' => b64urlEncode($auth['credentialId']),
        'public_key' => $key['pem'],
        'sign_count' => $auth['signCount'],
        'label' => $label,
    ]);
}

function webauthnLoginOptions(): array
{
    return [
        'challenge' => webauthnNewChallenge('login'),
        'rpId' => webauthnRpId(),
        'timeout' => 60000,
        'userVerification' => 'required',
        'allowCredentials' => [],
    ];
}

/** Returns the signed-in user's row, or throws. */
function webauthnFinishLogin(array $input): array
{
    $challenge = webauthnTakeChallenge('login');
    $credentialId = (string) ($input['id'] ?? '');
    $clientDataJson = b64urlDecode((string) ($input['clientDataJSON'] ?? ''));
    $authData = b64urlDecode((string) ($input['authenticatorData'] ?? ''));
    $signature = b64urlDecode((string) ($input['signature'] ?? ''));

    webauthnCheckClientData($clientDataJson, 'webauthn.get', $challenge);

    $statement = db()->prepare(
        'SELECT c.id AS credential_row_id, c.public_key, c.sign_count,
                u.id, u.name, u.email, u.avatar_url, u.preferred_currency, u.theme_preference
         FROM webauthn_credentials c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.credential_id = :credential_id
         LIMIT 1'
    );
    $statement->execute(['credential_id' => $credentialId]);
    $record = $statement->fetch();

    if (!$record) {
        throw new RuntimeException('This device is not set up for this account any more. Sign in with your password and turn it on again in Settings.');
    }

    $auth = webauthnParseAuthData($authData);
    if (!$auth['userPresent'] || !$auth['userVerified']) {
        throw new RuntimeException('Your device did not confirm it was you.');
    }

    $signedData = $authData . hash('sha256', $clientDataJson, true);
    if (openssl_verify($signedData, $signature, (string) $record['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('Sign-in could not be confirmed.');
    }

    $storedCount = (int) $record['sign_count'];
    if ($storedCount > 0 && $auth['signCount'] > 0 && $auth['signCount'] <= $storedCount) {
        throw new RuntimeException('Sign-in could not be confirmed.');
    }

    $update = db()->prepare('UPDATE webauthn_credentials SET sign_count = :sign_count, last_used_at = NOW() WHERE id = :id');
    $update->execute(['sign_count' => $auth['signCount'], 'id' => (int) $record['credential_row_id']]);

    return $record;
}
