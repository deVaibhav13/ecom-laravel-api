<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <title>API status · {{ $app }}</title>
    <style>
        * { box-sizing: border-box }
        body { margin: 0; background: #f4f6f8; font: 16px/1.5 system-ui,sans-serif; color: #162d3b }
        main { width: min(92%, 660px); margin: clamp(32px,10vh,110px) auto }
        header,footer,li { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px }
        header { font-weight: 650; margin-bottom: 22px }
        article { background: white; border: 1px solid #dce3e7; border-radius: 18px; overflow: hidden; box-shadow: 0 12px 34px #152e3d08 }
        section { padding: 30px; background: #e0f5ee; color: #085c48 }
        .degraded section { background: #fff0d7; color: #85460e }
        h1 { font-size: clamp(25px,5vw,34px); letter-spacing: -.035em; margin: 5px 0 0 }
        small { text-transform: uppercase; font-weight: 700; letter-spacing: .12em }
        ul { list-style: none; margin: 0; padding: 0 30px }
        li { padding: 21px 0; border-bottom: 1px solid #e8edef }
        strong { color: #08634c; font-size: 15px }
        strong::before { content: ''; display: inline-block; background: currentColor; width: 9px; height: 9px; border-radius: 50%; margin-right: 8px }
        .degraded li:last-child strong { color: #994618 }
        footer { padding: 22px 30px; font-size: 14px; color: #526878 }
        a { color: #095b65; font-weight: 600; text-underline-offset: 4px }
        footer a { background: #173d49; border-radius: 9px; color: white; padding: 10px 16px; text-decoration: none }
        p { font-size: 14px; text-align: center; color: #526878 }
    </style>
</head>
<body>
<main>
    <header>{{ $app }} <a href="{{ route('api.health', [], false) }}">View JSON</a></header>
    <article class="{{ $status }}">
        <section>
            <small>API status</small>
            <h1>{{ $status === 'healthy' ? 'All systems operational' : 'Database connection unavailable' }}</h1>
        </section>
        <ul>
            <li>Marketplace API <strong>Online</strong></li>
            <li>Database <strong>{{ ucfirst($database) }}</strong></li>
        </ul>
        <footer>
            <span>Last checked<br><time datetime="{{ $timestamp }}">{{ gmdate('d M Y, H:i:s', strtotime($timestamp)) }} UTC</time></span>
            <a href="{{ route('health.page', [], false) }}">Check again</a>
        </footer>
    </article>
    <p>Refreshes automatically every 60 seconds.</p>
</main>
</body>
</html>
