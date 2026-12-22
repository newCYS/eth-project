<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Helpdesk Staging — Ticket Attachment Preview</title>
    <style>
        :root {
            --bg: #0b0c10;
            --surface: #151722;
            --border: #272b3d;
            --accent: #e11d48;
            --text: #e2e8f0;
            --muted: #64748b;
        }
        body {
            font-family: monospace;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 30px;
        }
        .container {
            max-width: 920px;
            margin: 0 auto;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--border);
            padding-bottom: 14px;
            margin-bottom: 24px;
        }
        .badge {
            font-size: 0.75rem;
            padding: 3px 8px;
            border: 1px solid var(--border);
            border-radius: 4px;
            color: var(--muted);
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 22px;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        .attachment-card {
            background: #0d0f17;
            border: 1px solid var(--border);
            border-radius: 5px;
            padding: 14px;
        }
        .attachment-card img {
            width: 100%;
            height: 90px;
            object-fit: cover;
            border: 1px solid var(--border);
            border-radius: 3px;
            background: #12141e;
            margin-bottom: 10px;
        }
        .meta {
            font-size: 0.8rem;
            color: var(--muted);
            margin: 4px 0 10px;
        }
        a {
            color: #38bdf8;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
        code {
            background: #08090d;
            border: 1px solid var(--border);
            padding: 2px 6px;
            border-radius: 3px;
            color: #e2e8f0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <strong>OBLIVION HELPDESK STAGING // ATTACHMENT VIEWER</strong>
                <div style="color: var(--muted); font-size: 0.85rem; margin-top: 4px;">Ticket Asset Preview Endpoint: <code>img.php?file=&lt;attachment&gt;</code></div>
            </div>
            <span class="badge">DEV STAGING v1.0.4</span>
        </div>

        <div class="panel">
            <h3 style="margin-top: 0;">Recent Ticket Attachments</h3>
            <p style="color: var(--muted); font-size: 0.85rem;">Static staging preview gallery for helpdesk screenshot attachments served through <code>img.php</code>.</p>

            <div class="grid">
                <div class="attachment-card">
                    <img src="img.php?file=placeholder.svg" alt="INC-1042 Network Diagram">
                    <div><strong>INC-1042 // dmz-probe-mock.svg</strong></div>
                    <div class="meta">Requester: j.keller &bull; Type: image/svg+xml</div>
                    <a href="img.php?file=placeholder.svg">Open raw attachment &rarr;</a>
                </div>

                <div class="attachment-card">
                    <img src="img.php?file=placeholder.svg" alt="INC-1039 Backup Notice">
                    <div><strong>INC-1039 // backup-schedule.svg</strong></div>
                    <div class="meta">Requester: m.vance &bull; Type: image/svg+xml</div>
                    <a href="img.php?file=placeholder.svg">Open raw attachment &rarr;</a>
                </div>

                <div class="attachment-card">
                    <img src="img.php?file=placeholder.svg" alt="INC-1024 UI Preview">
                    <div><strong>INC-1024 // thumb-baseline.svg</strong></div>
                    <div class="meta">Requester: dev-ui &bull; Type: image/svg+xml</div>
                    <a href="img.php?file=placeholder.svg">Open raw attachment &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
