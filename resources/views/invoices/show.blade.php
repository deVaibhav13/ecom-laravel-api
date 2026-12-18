<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice INV-{{ $order->order_number }}</title>
<style>
body{font:15px/1.5 system-ui;color:#173147;margin:4% auto;padding:0 5%;max-width:820px}
header,section{display:flex;justify-content:space-between;align-items:start;gap:1rem;flex-wrap:wrap}
h1{margin:0}small{letter-spacing:.1em;text-transform:uppercase}
table{width:100%;border-collapse:collapse;margin:2rem 0}
td,th{border-bottom:1px solid #cbd5df;padding:.6rem;text-align:right;vertical-align:top}
td:first-child,th:first-child{text-align:left;overflow-wrap:anywhere}
.summary{max-width:360px;margin-left:auto}
button{background:#144e53;color:white;padding:.8rem;border:0;border-radius:6px;cursor:pointer}
@media print{button{display:none}body{margin:0;padding:0}tr,.summary{break-inside:avoid}}
</style>
</head>
<body>
<header><div><small>{{ config('app.name') }}</small><h1>Invoice INV-{{ $order->order_number }}</h1></div>
<button onclick="window.print()">Print / Save as PDF</button></header>
<hr>
<section>
<p><strong>Ship to</strong><br>{{ $order->ship_name }}<br>
{{ $order->ship_address_line1 }} {{ $order->ship_address_line2 }}<br>
{{ $order->ship_city }}, {{ $order->ship_state }} {{ $order->ship_postal_code }} {{ $order->ship_country }}</p>
<p>Order {{ $order->order_number }}<br>{{ $order->placed_at?->timezone(config('shop.timezone'))->format('d M Y') }}<br>
{{ strtoupper($order->payment_method) }} · {{ ucfirst($order->payment_status->value) }}<br>{{ config('shop.currency') }}</p>
</section>
<table>
<thead><tr><th>Item</th><th>Qty</th><th>Unit price</th><th>Amount</th></tr></thead>
<tbody>
@foreach($items as $item)
<tr><td>{{ $item->product_name }} {{ $item->variant }}<br>{{ $item->product_sku }}</td><td>{{ $item->quantity }}</td><td>{{ $item->unit_price }}</td><td>{{ $item->line_total }}</td></tr>
@endforeach
</tbody>
</table>
<table class="summary">
<tr><td>Subtotal</td><td>{{ $order->subtotal }}</td></tr>
<tr><td>Discount</td><td>−{{ $order->discount_total }}</td></tr>
<tr><td>Shipping</td><td>{{ $order->shipping_total }}</td></tr>
<tr><td>Tax</td><td>{{ $order->tax_total }}</td></tr>
<tr><th>Total</th><th>{{ config('shop.currency') }} {{ $order->grand_total }}</th></tr>
@if($refunds > 0)
<tr><td>Refunded</td><td>{{ number_format($refunds,2) }}</td></tr>
@endif
</table>
</body></html>
