<!DOCTYPE html>
<html lang="{{ $r['locale'] }}" dir="{{ $r['rtl'] ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('receipt.title') }} {{ $r['number'] }}</title>
<style>
  body { font-family: -apple-system, Segoe UI, Roboto, sans-serif; max-width: 560px; margin: 24px auto; padding: 0 16px; color: #111827; }
  h1 { color: #4B2861; font-size: 22px; margin-bottom: 4px; }
  .muted { color: #6B7280; font-size: 13px; }
  table { width: 100%; border-collapse: collapse; margin-top: 16px; }
  td { padding: 8px 0; border-bottom: 1px solid #F3F4F6; vertical-align: top; }
  td:last-child { text-align: end; font-weight: 600; }
  .total td { font-size: 18px; border-bottom: none; color: #4B2861; }
  @media print { button { display: none; } }
</style>
</head>
<body>
  <h1>inHaz — {{ __('receipt.title') }}</h1>
  <div class="muted">{{ $r['number'] }} · {{ __('receipt.trip') }} #{{ $r['trip_id'] }}</div>
  <table>
    <tr><td>{{ __('receipt.client') }}</td><td>{{ $r['client_name'] ?? '—' }}</td></tr>
    <tr><td>{{ __('receipt.driver') }}</td><td>{{ $r['driver_name'] ?? '—' }}</td></tr>
    <tr><td>{{ __('receipt.vehicle') }}</td><td>{{ $r['vehicle_type'] ?? '—' }}</td></tr>
    <tr><td>{{ __('receipt.from') }}</td><td>{{ $r['origin'] ?? '—' }}</td></tr>
    <tr><td>{{ __('receipt.to') }}</td><td>{{ $r['destination'] ?? '—' }}</td></tr>
    <tr><td>{{ __('receipt.picked') }}</td><td>{{ $r['picked_up_at'] ? \Illuminate\Support\Carbon::parse($r['picked_up_at'])->format('d/m/Y H:i') : '—' }}</td></tr>
    <tr><td>{{ __('receipt.delivered') }}</td><td>{{ $r['delivered_at'] ? \Illuminate\Support\Carbon::parse($r['delivered_at'])->format('d/m/Y H:i') : '—' }}</td></tr>
    <tr><td>{{ __('receipt.fare') }}</td><td>{{ number_format($r['total'], 2) }} MAD</td></tr>
    <tr><td>{{ __('receipt.method') }}</td><td>{{ __('receipt.cod') }}</td></tr>
    <tr class="total"><td>{{ __('receipt.total') }}</td><td>{{ number_format($r['total'], 2) }} MAD</td></tr>
  </table>
  <p class="muted">{{ __('receipt.note', ['rate' => $r['commission_note']['rate_percent']]) }}</p>
  <p class="muted" style="word-break: break-all">Signature: {{ $r['signature'] }}</p>
  <button onclick="window.print()">PDF / Imprimer</button>
</body>
</html>
