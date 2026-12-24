<?php

namespace App\Services\Hrm;

use RuntimeException;

/**
 * ZKTeco মেশিনের নিজস্ব TCP প্রোটোকল (port 4370) — শুধু হাজিরা পড়া (pyzk-এর মতো)।
 * মডিউল biometric, পথ "pull": সার্ভার public IP + port forward দিয়ে মেশিন থেকে টেনে আনে।
 * প্রতিটা TCP ফ্রেম: 50 50 82 7D + দৈর্ঘ্য (4 বাইট) + [cmd, checksum, session, reply (প্রতিটা 2 বাইট)] + ডেটা।
 * মেশিনে কিছু লেখা/মোছা হয় না।
 */
class ZkClient
{
    public const CMD_CONNECT = 1000;
    public const CMD_EXIT = 1001;
    public const CMD_ENABLEDEVICE = 1002;
    public const CMD_DISABLEDEVICE = 1003;
    public const CMD_ACK_OK = 2000;
    public const CMD_ACK_UNAUTH = 2005;
    public const CMD_AUTH = 1102;
    public const CMD_PREPARE_DATA = 1500;
    public const CMD_DATA = 1501;
    public const CMD_FREE_DATA = 1502;
    public const CMD_PREPARE_BUFFER = 1503;
    public const CMD_READ_BUFFER = 1504;
    public const CMD_ATTLOG_RRQ = 13;
    public const CMD_GET_FREE_SIZES = 50;
    public const CMD_OPTIONS_RRQ = 11;

    private const MAX_CHUNK = 0xFFC0;

    /** @var resource|null */
    private $sock = null;
    private int $session = 0;
    private int $reply = 65534;

    /** @param \Closure|null $connector টেস্টে নকল stream দিতে */
    public function __construct(private string $host, private int $port = 4370, private int $commKey = 0, private int $timeout = 10, private ?\Closure $connector = null) {}

    public function connect(): void
    {
        if ($this->connector) {
            $this->sock = ($this->connector)();
        } else {
            $sock = @stream_socket_client('tcp://'.$this->host.':'.$this->port, $errno, $err, $this->timeout);
            if (! $sock) {
                throw new RuntimeException("Can't reach the machine at {$this->host}:{$this->port} ({$err}). Check the public IP, port forward and that the machine is on.");
            }
            $this->sock = $sock;
        }
        stream_set_timeout($this->sock, $this->timeout);
        $this->session = 0;
        $this->reply = 65534;
        [$cmd, $session] = $this->command(self::CMD_CONNECT);
        $this->session = $session;
        if ($cmd === self::CMD_ACK_UNAUTH) {
            [$cmd] = $this->command(self::CMD_AUTH, self::commKey($this->commKey, $this->session));
            if ($cmd !== self::CMD_ACK_OK) {
                throw new RuntimeException('The machine refused the Comm Key. Use the same number as on the machine (COMM → PC Connection → Comm Key).');
            }
        } elseif ($cmd !== self::CMD_ACK_OK) {
            throw new RuntimeException('The machine did not accept the connection (reply '.$cmd.').');
        }
    }

    public function disconnect(): void
    {
        if ($this->sock) {
            try {
                $this->command(self::CMD_EXIT);
            } catch (\Throwable) {
            }
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    /** মেশিনের সিরিয়াল নম্বর (যেটা তালিকায় আছে তার সাথে মেলাতে) */
    public function serialNumber(): ?string
    {
        [$cmd, , $data] = $this->command(self::CMD_OPTIONS_RRQ, "~SerialNumber\0");
        if ($cmd !== self::CMD_ACK_OK) {
            return null;
        }
        $v = explode('=', rtrim($data, "\0"), 2)[1] ?? null;

        return $v !== null ? trim($v) : null;
    }

    /**
     * সব হাজিরা (মেশিনে যত জমা আছে)
     *
     * @return array<int, array{pin: string, at: string, state: ?int, verify: ?int}>
     */
    public function attendance(): array
    {
        [, , $sizes] = $this->command(self::CMD_GET_FREE_SIZES);
        $records = strlen($sizes) >= 40 ? unpack('V', substr($sizes, 32, 4))[1] : 0;
        if ($records <= 0) {
            return [];
        }
        $this->command(self::CMD_DISABLEDEVICE);
        try {
            $buf = $this->readBuffer(self::CMD_ATTLOG_RRQ);
        } finally {
            $this->command(self::CMD_ENABLEDEVICE);
        }

        return self::parseRecords($buf, $records);
    }

    /** @return array<int, array{pin: string, at: string, state: ?int, verify: ?int}> */
    public static function parseRecords(string $buf, int $records): array
    {
        if (strlen($buf) < 4 || $records <= 0) {
            return [];
        }
        $total = unpack('V', substr($buf, 0, 4))[1];
        $buf = substr($buf, 4);
        $size = intdiv($total, $records);
        $out = [];
        for ($off = 0; $off + $size <= strlen($buf) && $size > 0; $off += $size) {
            $r = substr($buf, $off, $size);
            if ($size >= 40) {
                $pin = rtrim(explode("\0", substr($r, 2, 24))[0]);
                // <H24sB4sB8s: uid, user_id, verify, সময়, punch state, ফাঁকা
                $verify = ord($r[26]);
                $t = unpack('V', substr($r, 27, 4))[1];
                $state = ord($r[31]);
                if ($pin === '') {
                    $pin = (string) unpack('v', substr($r, 0, 2))[1];
                }
            } elseif ($size >= 16) {
                $pin = (string) unpack('V', substr($r, 0, 4))[1];
                $t = unpack('V', substr($r, 4, 4))[1];
                $verify = ord($r[8]);
                $state = ord($r[9]);
            } elseif ($size >= 8) {
                $pin = (string) unpack('v', substr($r, 0, 2))[1];
                $verify = ord($r[2]);
                $t = unpack('V', substr($r, 3, 4))[1];
                $state = ord($r[7]);
            } else {
                break;
            }
            $out[] = ['pin' => $pin, 'at' => self::decodeTime($t), 'state' => $state, 'verify' => $verify];
        }

        return $out;
    }

    public static function decodeTime(int $t): string
    {
        $second = $t % 60; $t = intdiv($t, 60);
        $minute = $t % 60; $t = intdiv($t, 60);
        $hour = $t % 24; $t = intdiv($t, 24);
        $day = $t % 31 + 1; $t = intdiv($t, 31);
        $month = $t % 12 + 1; $t = intdiv($t, 12);

        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $t + 2000, $month, $day, $hour, $minute, $second);
    }

    public static function encodeTime(string $at): int
    {
        [$d, $h] = explode(' ', $at);
        [$y, $mo, $da] = array_map('intval', explode('-', $d));
        [$hh, $mi, $ss] = array_map('intval', explode(':', $h));

        return (((($y % 100) * 12 * 31 + (($mo - 1) * 31) + $da - 1) * 24 * 60 * 60) + ($hh * 60 + $mi) * 60 + $ss);
    }

    /** Comm Key + session → ৪ বাইট (ZKTeco-র নিয়ম) */
    public static function commKey(int $key, int $session, int $ticks = 50): string
    {
        $k = 0;
        for ($i = 0; $i < 32; $i++) {
            $k = ($key & (1 << $i)) ? (($k << 1) | 1) : ($k << 1);
            $k &= 0xFFFFFFFF;
        }
        $k = ($k + $session) & 0xFFFFFFFF;
        $b = array_values(unpack('C4', pack('V', $k)));
        $b = [$b[0] ^ ord('Z'), $b[1] ^ ord('K'), $b[2] ^ ord('S'), $b[3] ^ ord('O')];
        // দুই 16-বিট অর্ধেক অদলবদল
        $b = [$b[2], $b[3], $b[0], $b[1]];
        $t = 0xFF & $ticks;

        return pack('C4', $b[0] ^ $t, $b[1] ^ $t, $t, $b[3] ^ $t);
    }

    public static function checksum(string $p): int
    {
        $sum = 0;
        $len = strlen($p);
        for ($i = 0; $i + 1 < $len; $i += 2) {
            $sum += ord($p[$i]) | (ord($p[$i + 1]) << 8);
            if ($sum > 65535) {
                $sum -= 65535;
            }
        }
        if ($len % 2) {
            $sum += ord($p[$len - 1]);
        }
        while ($sum > 65535) {
            $sum -= 65535;
        }
        $sum = ~$sum;
        while ($sum < 0) {
            $sum += 65535;
        }

        return $sum & 0xFFFF;
    }

    /** একটা প্যাকেট (TCP ফ্রেম ছাড়া): cmd, checksum, session, reply + ডেটা */
    public static function packet(int $cmd, string $data, int $session, int $reply): string
    {
        $sum = self::checksum(pack('v4', $cmd, 0, $session, $reply).$data);
        $reply = $reply + 1 >= 65535 ? $reply + 1 - 65535 : $reply + 1;

        return pack('v4', $cmd, $sum, $session, $reply).$data;
    }

    /** @return array{0: int, 1: int, 2: string} [cmd, session, data] */
    private function command(int $cmd, string $data = ''): array
    {
        $p = self::packet($cmd, $data, $this->session, $this->reply);
        $this->write(pack('vvV', 0x5050, 0x7D82, strlen($p)).$p);

        return $this->readFrame();
    }

    /** @return array{0: int, 1: int, 2: string} */
    private function readFrame(): array
    {
        $top = $this->read(8);
        $h = unpack('va/vb/Vlen', $top);
        if ($h['a'] !== 0x5050 || $h['b'] !== 0x7D82 || $h['len'] < 8 || $h['len'] > 16_000_000) {
            throw new RuntimeException('The machine sent an unexpected answer.');
        }
        $body = $this->read($h['len']);
        $x = unpack('vcmd/vsum/vsession/vreply', substr($body, 0, 8));
        $this->reply = $x['reply'];

        return [$x['cmd'], $x['session'], substr($body, 8)];
    }

    private function readBuffer(int $command): string
    {
        [$cmd, , $data] = $this->command(self::CMD_PREPARE_BUFFER, pack('cvVV', 1, $command, 0, 0));
        if ($cmd === self::CMD_DATA) {
            return $data;
        }
        if ($cmd !== self::CMD_ACK_OK || strlen($data) < 5) {
            throw new RuntimeException('The machine did not send the attendance data.');
        }
        $size = unpack('V', substr($data, 1, 4))[1];
        $out = '';
        for ($start = 0; $start < $size; $start += self::MAX_CHUNK) {
            $out .= $this->readChunk($start, min(self::MAX_CHUNK, $size - $start));
        }
        $this->command(self::CMD_FREE_DATA);

        return $out;
    }

    private function readChunk(int $start, int $size): string
    {
        [$cmd, , $data] = $this->command(self::CMD_READ_BUFFER, pack('VV', $start, $size));
        if ($cmd === self::CMD_DATA) {
            return $data;
        }
        if ($cmd !== self::CMD_PREPARE_DATA) {
            throw new RuntimeException('Reading the machine failed (reply '.$cmd.').');
        }
        $out = '';
        while (strlen($out) < $size) {
            [$c, , $d] = $this->readFrame();
            if ($c === self::CMD_DATA) {
                $out .= $d;
            } elseif ($c === self::CMD_ACK_OK) {
                return $out;
            } else {
                throw new RuntimeException('Reading the machine failed (reply '.$c.').');
            }
        }
        // শেষে মেশিন ACK_OK পাঠায়
        [$c] = $this->readFrame();

        return $out;
    }

    private function write(string $bytes): void
    {
        if (@fwrite($this->sock, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Lost the connection to the machine.');
        }
    }

    private function read(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = @fread($this->sock, $n - strlen($buf));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->sock);
                throw new RuntimeException($meta['timed_out'] ?? false ? 'The machine did not answer in time.' : 'Lost the connection to the machine.');
            }
            $buf .= $chunk;
        }

        return $buf;
    }
}
