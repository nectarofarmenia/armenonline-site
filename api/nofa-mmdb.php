<?php
// Minimal MaxMind DB (.mmdb) reader: enough to look up an IP in DB-IP Lite (city / ASN) on our own server,
// so a visitor's IP is never sent to another company. Format spec: https://maxmind.github.io/MaxMind-DB/
final class NofaMmdb {
  private $f; private $nodeCount; private $rec; private $treeSize; private $dataStart; private $ipv; private $ipv4Start = null;
  public $meta = [];
  public function __construct(string $path) {
    $this->f = fopen($path, 'rb'); if (!$this->f) { throw new RuntimeException('open'); }
    $size = fstat($this->f)['size']; $tail = min($size, 131072); fseek($this->f, $size - $tail); $buf = fread($this->f, $tail);
    $p = strrpos($buf, "\xAB\xCD\xEFMaxMind.com"); if ($p === false) { throw new RuntimeException('meta'); }
    $mstart = $size - $tail + $p + 14; [$this->meta] = $this->decode($mstart, $mstart);
    $this->nodeCount = (int) $this->meta['node_count']; $this->rec = (int) $this->meta['record_size']; $this->ipv = (int) $this->meta['ip_version'];
    if (!in_array($this->rec, [24, 28, 32], true)) { throw new RuntimeException('record'); }
    $this->treeSize = intdiv($this->rec * 2, 8) * $this->nodeCount; $this->dataStart = $this->treeSize + 16;
  }
  private function read(int $off, int $n): string { if ($n <= 0) { return ''; } fseek($this->f, $off); $s = fread($this->f, $n); if ($s === false || strlen($s) !== $n) { throw new RuntimeException('read'); } return $s; }
  private function node(int $n, int $bit): int {
    $bs = intdiv($this->rec * 2, 8); $b = $this->read($n * $bs, $bs);
    if ($this->rec === 24) { $s = $bit ? substr($b, 3, 3) : substr($b, 0, 3); return unpack('N', "\0" . $s)[1]; }
    if ($this->rec === 32) { return unpack('N', $bit ? substr($b, 4, 4) : substr($b, 0, 4))[1]; }
    $mid = ord($b[3]); // 28 bits
    if ($bit) { return (($mid & 0x0F) << 24) | unpack('N', "\0" . substr($b, 4, 3))[1]; }
    return (($mid & 0xF0) << 20) | unpack('N', "\0" . substr($b, 0, 3))[1];
  }
  public function get(string $ip) {
    $bin = @inet_pton($ip); if ($bin === false) { return null; }
    $bits = strlen($bin) * 8; $n = 0;
    if (strlen($bin) === 4 && $this->ipv === 6) { // IPv4 lives under ::/96
      if ($this->ipv4Start === null) { $s = 0; for ($i = 0; $i < 96 && $s < $this->nodeCount; $i++) { $s = $this->node($s, 0); } $this->ipv4Start = $s; } $n = $this->ipv4Start;
    } elseif (strlen($bin) === 16 && $this->ipv === 4) { return null; }
    for ($i = 0; $i < $bits && $n < $this->nodeCount; $i++) { $bit = (ord($bin[$i >> 3]) >> (7 - ($i & 7))) & 1; $n = $this->node($n, $bit); }
    if ($n === $this->nodeCount || $n < $this->nodeCount) { return null; }
    $off = ($n - $this->nodeCount) + $this->treeSize; [$v] = $this->decode($off, $this->dataStart); return $v;
  }
  // returns [value, next offset]; $base = start of the data section (pointers are relative to it)
  private function decode(int $off, int $base, int $depth = 0) {
    if ($depth > 32) { throw new RuntimeException('depth'); }
    $c = ord($this->read($off, 1)); $off++; $type = $c >> 5;
    if ($type === 1) { // pointer
      $ss = ($c >> 3) & 3; $v = $c & 7;
      if ($ss === 0) { $p = ($v << 8) | ord($this->read($off, 1)); $off += 1; }
      elseif ($ss === 1) { $p = (($v << 16) | unpack('n', $this->read($off, 2))[1]) + 2048; $off += 2; }
      elseif ($ss === 2) { $p = (($v << 24) | unpack('N', "\0" . $this->read($off, 3))[1]) + 526336; $off += 3; }
      else { $p = unpack('N', $this->read($off, 4))[1]; $off += 4; }
      [$val] = $this->decode($base + $p, $base, $depth + 1); return [$val, $off];
    }
    if ($type === 0) { $type = 7 + ord($this->read($off, 1)); $off++; }
    $size = $c & 0x1F;
    if ($size === 29) { $size = 29 + ord($this->read($off, 1)); $off += 1; }
    elseif ($size === 30) { $size = 285 + unpack('n', $this->read($off, 2))[1]; $off += 2; }
    elseif ($size === 31) { $size = 65821 + unpack('N', "\0" . $this->read($off, 3))[1]; $off += 3; }
    switch ($type) {
      case 2: return [$this->read($off, $size), $off + $size];
      case 3: return [unpack('E', $this->read($off, 8))[1], $off + 8];
      case 4: return [$this->read($off, $size), $off + $size];
      case 5: case 6: case 9: case 10: $v = 0; $b = $this->read($off, $size); for ($i = 0; $i < $size; $i++) { $v = $v * 256 + ord($b[$i]); } return [$v, $off + $size];
      case 8: $b = str_pad($this->read($off, $size), 4, ($size && (ord($this->read($off, 1)) & 0x80)) ? "\xFF" : "\0", STR_PAD_LEFT); return [unpack('l', strrev($b))[1], $off + $size];
      case 7: $m = []; for ($i = 0; $i < $size; $i++) { [$k, $off] = $this->decode($off, $base, $depth + 1); [$v, $off] = $this->decode($off, $base, $depth + 1); $m[(string) $k] = $v; } return [$m, $off];
      case 11: $a = []; for ($i = 0; $i < $size; $i++) { [$v, $off] = $this->decode($off, $base, $depth + 1); $a[] = $v; } return [$a, $off];
      case 14: return [$size !== 0, $off];
      case 15: return [unpack('G', $this->read($off, 4))[1], $off + 4];
      default: return [null, $off + $size];
    }
  }
}
