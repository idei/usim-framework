{{-- @usim: feature="core", type="view" --}}
@php
    $showLocalDesignTools = \Idei\Usim\Support\DesignOverlayConfig::enabled()
        && app(\Idei\Usim\Design\DesignSessionManager::class)->isLoopbackRequest(request());
@endphp
<div class="wf">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap');

        .wf {
            --wf-bg: #090e18;
            --wf-bg-soft: #0e1626;
            --wf-surface: rgba(16, 24, 40, 0.9);
            --wf-surface-elevated: #162033;
            --wf-surface-card: #101828;
            --wf-border: rgba(148, 163, 184, 0.16);
            --wf-border-strong: rgba(148, 163, 184, 0.28);
            --wf-text: #eaf0fb;
            --wf-text-strong: #f8fbff;
            --wf-muted: #9eb0cb;
            --wf-accent: #10d9a8;
            --wf-accent-soft: rgba(16, 217, 168, 0.12);
            --wf-accent-border: rgba(16, 217, 168, 0.34);
            --wf-accent-2: #38bdf8;
            --wf-accent-2-soft: rgba(56, 189, 248, 0.12);
            --wf-accent-3: #a78bfa;
            --wf-accent-3-soft: rgba(167, 139, 250, 0.13);
            --wf-warn: #f59e0b;
            --wf-warn-soft: rgba(245, 158, 11, 0.13);
            --wf-code-bg: #0b1120;
            --wf-code-header: #080d19;
            --wf-code-border: rgba(148, 163, 184, 0.18);
            --wf-code-text: #dbe7f8;
            --wf-shadow: 0 22px 54px rgba(2, 6, 16, 0.42);
            --wf-shadow-sm: 0 8px 22px rgba(2, 6, 16, 0.26);
            --wf-radius: 14px;
            --wf-radius-sm: 10px;
            --wf-btn-text: #06211b;
            --wf-svg-bg: #0c1424;
            --wf-svg-node: #131e33;
            --wf-svg-node-alt: #0f1a2e;
            --wf-svg-line: #476285;
            --wf-svg-pill: rgba(16, 217, 168, 0.14);
            --wf-font-display: "Space Grotesk", "Segoe UI", sans-serif;
            --wf-font-body: "Plus Jakarta Sans", "Segoe UI", sans-serif;
            --wf-font-mono: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;

            position: relative;
            overflow-x: hidden;
            width: 100%;
            background:
                radial-gradient(ellipse 70% 420px at 14% 0%, rgba(16, 217, 168, 0.12), transparent 68%),
                radial-gradient(ellipse 65% 380px at 88% 4%, rgba(56, 189, 248, 0.12), transparent 65%),
                var(--wf-bg);
            color: var(--wf-text);
            font-family: var(--wf-font-body);
            line-height: 1.6;
            padding: clamp(0.75rem, 2vw, 1.5rem) clamp(0.85rem, 2.5vw, 1.75rem) 2.5rem;
            box-sizing: border-box;
        }

        .wf[data-theme="light"],
        html[data-theme="light"] .wf,
        body[data-theme="light"] .wf {
            --wf-bg: #c4cdd9;
            --wf-bg-soft: #cdd5e0;
            --wf-surface: rgba(214, 221, 231, 0.92);
            --wf-surface-elevated: #dce2eb;
            --wf-surface-card: #d6dde7;
            --wf-border: #a6b3c6;
            --wf-border-strong: #8798b1;
            --wf-text: #16202f;
            --wf-text-strong: #0e1726;
            --wf-muted: #47586f;
            --wf-accent: #0f766e;
            --wf-accent-soft: rgba(15, 118, 110, 0.12);
            --wf-accent-border: rgba(15, 118, 110, 0.34);
            --wf-accent-2: #1f66b2;
            --wf-accent-2-soft: rgba(31, 102, 178, 0.12);
            --wf-accent-3: #6d28d9;
            --wf-accent-3-soft: rgba(109, 40, 217, 0.11);
            --wf-warn: #a86209;
            --wf-warn-soft: rgba(168, 98, 9, 0.13);
            --wf-code-bg: #0b1120;
            --wf-code-header: #080d19;
            --wf-code-border: #263449;
            --wf-code-text: #dbe7f8;
            --wf-shadow: 0 18px 40px rgba(15, 23, 36, 0.14);
            --wf-shadow-sm: 0 6px 18px rgba(15, 23, 36, 0.10);
            --wf-btn-text: #f1f7f6;
            --wf-svg-bg: #cdd5e0;
            --wf-svg-node: #dce2eb;
            --wf-svg-node-alt: #d6dde7;
            --wf-svg-line: #5b6e87;
            --wf-svg-pill: rgba(15, 118, 110, 0.13);
            background:
                radial-gradient(ellipse 68% 360px at 14% 0%, rgba(15, 118, 110, 0.10), transparent 68%),
                radial-gradient(ellipse 64% 340px at 88% 4%, rgba(31, 102, 178, 0.10), transparent 66%),
                var(--wf-bg);
        }

        .wf *,
        .wf *::before,
        .wf *::after {
            box-sizing: border-box;
        }

        .wf a {
            color: inherit;
            text-decoration: none;
        }

        .wf-shell {
            max-width: 1260px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: clamp(2.5rem, 5vw, 4.25rem);
        }

        /* ─── Top Quick-Jump Bar (in-flow, never collides with MainLayout header) ─── */
        .wf-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.72rem 1rem;
            border: 1px solid var(--wf-border);
            border-radius: 999px;
            background: var(--wf-surface);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            box-shadow: var(--wf-shadow-sm);
            flex-wrap: wrap;
        }

        .wf-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            font-family: var(--wf-font-display);
            font-weight: 700;
            font-size: 1.02rem;
            letter-spacing: -0.02em;
            color: var(--wf-text-strong);
        }

        .wf-brand-mark {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: linear-gradient(135deg, var(--wf-accent), var(--wf-accent-2));
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(16, 217, 168, 0.25);
        }

        .wf-version-pill {
            font-family: var(--wf-font-mono);
            font-size: 0.7rem;
            font-weight: 600;
            padding: 0.16rem 0.5rem;
            border-radius: 999px;
            color: var(--wf-accent);
            background: var(--wf-accent-soft);
            border: 1px solid var(--wf-accent-border);
        }

        .wf-nav-links {
            display: flex;
            align-items: center;
            gap: 0.25rem;
            flex-wrap: wrap;
        }

        .wf-nav-link {
            font-size: 0.84rem;
            font-weight: 500;
            color: var(--wf-muted);
            padding: 0.38rem 0.7rem;
            border-radius: 999px;
            transition: color 0.18s ease, background 0.18s ease;
        }

        .wf-nav-link:hover {
            color: var(--wf-text-strong);
            background: var(--wf-surface-elevated);
        }

        .wf-topbar-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* ─── Buttons ─── */
        .wf-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            padding: 0.65rem 1.05rem;
            border-radius: 10px;
            font-family: var(--wf-font-body);
            font-size: 0.88rem;
            font-weight: 600;
            line-height: 1.1;
            border: 1px solid transparent;
            cursor: pointer;
            transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease, background 0.16s ease;
            white-space: nowrap;
        }

        .wf-btn:hover {
            transform: translateY(-1px);
        }

        .wf-btn-sm {
            padding: 0.45rem 0.82rem;
            font-size: 0.8rem;
            border-radius: 999px;
        }

        .wf-btn-primary {
            background: linear-gradient(135deg, var(--wf-accent), var(--wf-accent-2));
            color: var(--wf-btn-text);
            box-shadow: 0 10px 24px rgba(15, 118, 110, 0.25);
        }

        .wf-btn-secondary {
            background: var(--wf-surface-elevated);
            color: var(--wf-text-strong);
            border-color: var(--wf-border-strong);
        }

        .wf-btn-secondary:hover {
            border-color: var(--wf-accent);
        }

        .wf-btn-ghost {
            background: transparent;
            color: var(--wf-muted);
            border-color: var(--wf-border);
        }

        .wf-btn-ghost:hover {
            color: var(--wf-text-strong);
            border-color: var(--wf-border-strong);
            background: var(--wf-surface-elevated);
        }

        /* ─── Hero ─── */
        .wf-hero {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
            gap: clamp(1.5rem, 3vw, 2.5rem);
            align-items: start;
            padding: clamp(1.5rem, 3.2vw, 2.6rem);
            border-radius: 20px;
            border: 1px solid var(--wf-border);
            background: var(--wf-surface);
            box-shadow: var(--wf-shadow);
            position: relative;
            overflow: hidden;
        }

        .wf-hero::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(var(--wf-border) 1px, transparent 1px),
                linear-gradient(90deg, var(--wf-border) 1px, transparent 1px);
            background-size: 46px 46px;
            opacity: 0.24;
            mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.45), transparent 78%);
            -webkit-mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.45), transparent 78%);
            pointer-events: none;
        }

        .wf-hero-copy,
        .wf-hero-preview {
            position: relative;
            z-index: 1;
            min-width: 0;
        }

        .wf-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.34rem 0.78rem;
            border-radius: 999px;
            font-family: var(--wf-font-mono);
            font-size: 0.73rem;
            font-weight: 600;
            letter-spacing: 0.03em;
            color: var(--wf-accent);
            background: var(--wf-accent-soft);
            border: 1px solid var(--wf-accent-border);
            margin: 0 0 1.1rem;
        }

        .wf-pulse-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--wf-accent);
            box-shadow: 0 0 0 4px var(--wf-accent-soft);
            flex: 0 0 auto;
        }

        .wf-hero-title {
            margin: 0;
            font-family: var(--wf-font-display);
            font-size: clamp(2rem, 4.1vw, 3.15rem);
            font-weight: 700;
            line-height: 1.07;
            letter-spacing: -0.032em;
            color: var(--wf-text-strong);
        }

        .wf-hero-accent {
            display: block;
            margin-top: 0.35rem;
            font-size: clamp(1.1rem, 2vw, 1.4rem);
            font-weight: 600;
            letter-spacing: -0.015em;
            background: linear-gradient(95deg, var(--wf-accent), var(--wf-accent-2));
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .wf-hero-lead {
            margin: 1.05rem 0 0;
            font-size: clamp(0.95rem, 1.3vw, 1.05rem);
            color: var(--wf-muted);
            line-height: 1.65;
            max-width: 58ch;
        }

        .wf-hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            margin-top: 1.45rem;
        }

        .wf-stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
            margin-top: 1.55rem;
        }

        .wf-stat {
            padding: 0.78rem 0.9rem;
            border-radius: var(--wf-radius-sm);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-elevated);
        }

        .wf-stat strong {
            display: block;
            font-family: var(--wf-font-display);
            font-size: 1.02rem;
            color: var(--wf-text-strong);
            line-height: 1.25;
        }

        .wf-stat span {
            display: block;
            margin-top: 0.14rem;
            font-family: var(--wf-font-mono);
            font-size: 0.71rem;
            color: var(--wf-muted);
        }

        /* ─── Code Window (always dark for crisp contrast in both themes) ─── */
        .wf-code-win {
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-code-border);
            background: var(--wf-code-bg);
            box-shadow: var(--wf-shadow-sm);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .wf-code-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.62rem 0.85rem;
            background: var(--wf-code-header);
            border-bottom: 1px solid var(--wf-code-border);
            flex-wrap: wrap;
        }

        .wf-code-dots {
            display: inline-flex;
            align-items: center;
            gap: 0.36rem;
            flex: 0 0 auto;
        }

        .wf-code-dots span {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
        }

        .wf-code-dots .d-r { background: #ef4444; }
        .wf-code-dots .d-y { background: #f59e0b; }
        .wf-code-dots .d-g { background: #10b981; }

        .wf-code-tabs {
            display: flex;
            align-items: center;
            gap: 0.3rem;
            flex-wrap: wrap;
            min-width: 0;
        }

        .wf-code-tab {
            appearance: none;
            background: transparent;
            border: 1px solid transparent;
            color: #94a3b8;
            font-family: var(--wf-font-mono);
            font-size: 0.71rem;
            padding: 0.28rem 0.62rem;
            border-radius: 6px;
            cursor: pointer;
            transition: color 0.15s ease, background 0.15s ease, border-color 0.15s ease;
        }

        .wf-code-tab:hover {
            color: #e2e8f0;
            background: rgba(148, 163, 184, 0.1);
        }

        .wf-code-tab.is-active {
            color: #e6fff8;
            background: rgba(16, 217, 168, 0.14);
            border-color: rgba(16, 217, 168, 0.35);
        }

        .wf-code-file {
            font-family: var(--wf-font-mono);
            font-size: 0.72rem;
            color: #94a3b8;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .wf-copy-btn {
            appearance: none;
            display: inline-flex;
            align-items: center;
            gap: 0.32rem;
            padding: 0.26rem 0.6rem;
            border-radius: 6px;
            border: 1px solid rgba(148, 163, 184, 0.26);
            background: rgba(255, 255, 255, 0.04);
            color: #cbd5e1;
            font-family: var(--wf-font-mono);
            font-size: 0.69rem;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
            flex: 0 0 auto;
        }

        .wf-copy-btn:hover {
            background: rgba(56, 189, 248, 0.14);
            border-color: rgba(56, 189, 248, 0.4);
            color: #f8fafc;
        }

        .wf-copy-btn.is-copied {
            background: rgba(16, 217, 168, 0.18);
            border-color: rgba(16, 217, 168, 0.5);
            color: #a7f3d0;
        }

        .wf-pre {
            margin: 0;
            padding: 1rem 1.05rem;
            font-family: var(--wf-font-mono);
            font-size: 0.77rem;
            line-height: 1.62;
            color: var(--wf-code-text);
            overflow-x: auto;
            white-space: pre;
            tab-size: 4;
        }

        .wf-pre code {
            font-family: inherit;
        }

        .tok-kw { color: #f472b6; }
        .tok-cls { color: #7dd3fc; }
        .tok-fn { color: #c4b5fd; }
        .tok-str { color: #6ee7b7; }
        .tok-cm { color: #64748b; font-style: italic; }
        .tok-key { color: #93c5fd; }
        .tok-cmd { color: #34d399; font-weight: 500; }
        .tok-flag { color: #fbbf24; }
        .tok-var { color: #fda4af; }
        .tok-attr { color: #f9a8d4; }

        /* ─── Section Headers ─── */
        .wf-section {
            display: flex;
            flex-direction: column;
            gap: 1.45rem;
            scroll-margin-top: 1.25rem;
        }

        .wf-section-head {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            max-width: 72ch;
        }

        .wf-section-tag {
            display: inline-flex;
            align-self: flex-start;
            align-items: center;
            gap: 0.45rem;
            font-family: var(--wf-font-mono);
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--wf-accent);
        }

        .wf-section-tag::before {
            content: '//';
            opacity: 0.55;
        }

        .wf-section-title {
            margin: 0;
            font-family: var(--wf-font-display);
            font-size: clamp(1.5rem, 2.7vw, 2.15rem);
            font-weight: 700;
            letter-spacing: -0.025em;
            line-height: 1.16;
            color: var(--wf-text-strong);
        }

        .wf-section-lead {
            margin: 0;
            font-size: 0.98rem;
            color: var(--wf-muted);
            line-height: 1.62;
        }

        /* ─── Bento / What's New Grid ─── */
        .wf-bento {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .wf-card {
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
            padding: 1.25rem;
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-card);
            box-shadow: var(--wf-shadow-sm);
            transition: border-color 0.18s ease, transform 0.18s ease;
        }

        .wf-card:hover {
            border-color: var(--wf-accent-border);
            transform: translateY(-2px);
        }

        .wf-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.6rem;
        }

        .wf-icon-box {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--wf-accent-soft);
            border: 1px solid var(--wf-accent-border);
            color: var(--wf-accent);
            flex: 0 0 auto;
        }

        .wf-icon-box.is-blue {
            background: var(--wf-accent-2-soft);
            border-color: rgba(56, 189, 248, 0.34);
            color: var(--wf-accent-2);
        }

        .wf-icon-box.is-violet {
            background: var(--wf-accent-3-soft);
            border-color: rgba(167, 139, 250, 0.34);
            color: var(--wf-accent-3);
        }

        .wf-icon-box.is-amber {
            background: var(--wf-warn-soft);
            border-color: rgba(245, 158, 11, 0.34);
            color: var(--wf-warn);
        }

        .wf-badge {
            font-family: var(--wf-font-mono);
            font-size: 0.68rem;
            font-weight: 600;
            padding: 0.2rem 0.56rem;
            border-radius: 999px;
            background: var(--wf-surface-elevated);
            border: 1px solid var(--wf-border-strong);
            color: var(--wf-muted);
            white-space: nowrap;
        }

        .wf-badge.is-accent {
            color: var(--wf-accent);
            background: var(--wf-accent-soft);
            border-color: var(--wf-accent-border);
        }

        .wf-card h3 {
            margin: 0;
            font-family: var(--wf-font-display);
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--wf-text-strong);
            letter-spacing: -0.015em;
            line-height: 1.28;
        }

        .wf-card p {
            margin: 0;
            font-size: 0.89rem;
            color: var(--wf-muted);
            line-height: 1.58;
        }

        .wf-card-meta {
            margin-top: auto;
            padding-top: 0.65rem;
            border-top: 1px dashed var(--wf-border);
            font-family: var(--wf-font-mono);
            font-size: 0.72rem;
            color: var(--wf-accent-2);
        }

        /* ─── Architecture Diagram ─── */
        .wf-arch-frame {
            border-radius: 18px;
            border: 1px solid var(--wf-border);
            background: var(--wf-surface);
            box-shadow: var(--wf-shadow-sm);
            padding: clamp(0.85rem, 2vw, 1.35rem);
            overflow-x: auto;
        }

        .wf-arch-svg {
            display: block;
            width: 100%;
            min-width: 720px;
            height: auto;
        }

        .wf-arch-pillars {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.9rem;
        }

        /* ─── Design Tools Showcase ─── */
        .wf-local-note {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            align-self: flex-start;
            padding: 0.48rem 0.85rem;
            border-radius: 999px;
            font-size: 0.78rem;
            color: var(--wf-muted);
            background: var(--wf-surface-elevated);
            border: 1px solid var(--wf-border-strong);
        }

        .wf-local-note::before {
            content: '';
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--wf-warn);
            flex: 0 0 auto;
        }

        .wf-design-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .wf-design-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 0.95rem;
            align-items: stretch;
        }

        .wf-mockup {
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border-strong);
            background: var(--wf-surface-card);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            min-height: 220px;
        }

        .wf-mockup-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.52rem 0.8rem;
            background: var(--wf-surface-elevated);
            border-bottom: 1px solid var(--wf-border);
            font-family: var(--wf-font-mono);
            font-size: 0.7rem;
            color: var(--wf-muted);
        }

        .wf-mockup-body {
            flex: 1;
            display: grid;
            gap: 0.55rem;
            padding: 0.78rem;
            grid-template-columns: 0.8fr 1.35fr 0.85fr;
        }

        .wf-mockup-body.is-two {
            grid-template-columns: 1.3fr 0.9fr;
        }

        .wf-mockup-body.is-stack {
            grid-template-columns: 1fr;
        }

        .wf-mockup-pane {
            border-radius: 9px;
            border: 1px dashed var(--wf-border-strong);
            background: var(--wf-surface-elevated);
            padding: 0.58rem;
            display: flex;
            flex-direction: column;
            gap: 0.36rem;
            font-family: var(--wf-font-mono);
            font-size: 0.67rem;
            color: var(--wf-muted);
        }

        .wf-mockup-pane strong {
            color: var(--wf-text-strong);
            font-size: 0.69rem;
            margin-bottom: 0.1rem;
        }

        .wf-mockup-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.22rem 0.48rem;
            border-radius: 6px;
            background: var(--wf-accent-soft);
            border: 1px solid var(--wf-accent-border);
            color: var(--wf-accent);
            font-size: 0.65rem;
            font-weight: 600;
            width: fit-content;
        }

        .wf-mockup-pill.is-blue {
            background: var(--wf-accent-2-soft);
            border-color: rgba(56, 189, 248, 0.34);
            color: var(--wf-accent-2);
        }

        .wf-mockup-pill.is-violet {
            background: var(--wf-accent-3-soft);
            border-color: rgba(167, 139, 250, 0.34);
            color: var(--wf-accent-3);
        }

        .wf-mockup-pill.is-amber {
            background: var(--wf-warn-soft);
            border-color: rgba(245, 158, 11, 0.34);
            color: var(--wf-warn);
        }

        .wf-mockup-row {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
            align-items: center;
        }

        .wf-mockup-canvas-box {
            height: 22px;
            border-radius: 6px;
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-card);
        }

        .wf-mockup-canvas-box.is-primary {
            border-color: var(--wf-accent-border);
            background: var(--wf-accent-soft);
        }

        /* ─── CLI Commands ─── */
        .wf-filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
        }

        .wf-filter-btn {
            appearance: none;
            padding: 0.44rem 0.9rem;
            border-radius: 999px;
            border: 1px solid var(--wf-border-strong);
            background: var(--wf-surface-card);
            color: var(--wf-muted);
            font-family: var(--wf-font-body);
            font-size: 0.82rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .wf-filter-btn:hover {
            color: var(--wf-text-strong);
            border-color: var(--wf-accent);
        }

        .wf-filter-btn.is-active {
            color: var(--wf-btn-text);
            background: var(--wf-accent);
            border-color: var(--wf-accent);
        }

        .wf-cmd-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.95rem;
        }

        .wf-cmd-card {
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
            padding: 1.05rem;
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-card);
            box-shadow: var(--wf-shadow-sm);
            min-width: 0;
        }

        .wf-cmd-card[hidden] {
            display: none !important;
        }

        .wf-cmd-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }

        .wf-cmd-name {
            font-family: var(--wf-font-mono);
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--wf-text-strong);
        }

        .wf-cmd-summary {
            margin: 0;
            font-size: 0.84rem;
            color: var(--wf-muted);
            line-height: 1.5;
        }

        .wf-cmd-card .wf-code-win {
            margin-top: auto;
        }

        .wf-cmd-card .wf-pre {
            font-size: 0.72rem;
            padding: 0.78rem 0.88rem;
            line-height: 1.58;
        }

        /* ─── Examples Tabs ─── */
        .wf-tabs-shell {
            display: flex;
            flex-direction: column;
            gap: 1.05rem;
            padding: clamp(1rem, 2.4vw, 1.5rem);
            border-radius: 18px;
            border: 1px solid var(--wf-border);
            background: var(--wf-surface);
            box-shadow: var(--wf-shadow-sm);
        }

        .wf-tab-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            padding-bottom: 0.9rem;
            border-bottom: 1px solid var(--wf-border);
        }

        .wf-tab-btn {
            appearance: none;
            padding: 0.48rem 0.95rem;
            border-radius: 10px;
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-elevated);
            color: var(--wf-muted);
            font-family: var(--wf-font-body);
            font-size: 0.83rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.16s ease;
        }

        .wf-tab-btn:hover {
            color: var(--wf-text-strong);
            border-color: var(--wf-border-strong);
        }

        .wf-tab-btn.is-active {
            color: var(--wf-accent);
            background: var(--wf-accent-soft);
            border-color: var(--wf-accent-border);
        }

        .wf-example-panel[hidden] {
            display: none !important;
        }

        .wf-example-panel {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .wf-example-meta h3 {
            margin: 0.45rem 0 0.35rem;
            font-family: var(--wf-font-display);
            font-size: 1.2rem;
            color: var(--wf-text-strong);
        }

        .wf-example-meta p {
            margin: 0;
            font-size: 0.92rem;
            color: var(--wf-muted);
            max-width: 78ch;
        }

        .wf-example-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.95rem;
        }

        .wf-tips {
            margin: 0;
            padding: 0;
            list-style: none;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.7rem;
        }

        .wf-tips li {
            font-size: 0.83rem;
            color: var(--wf-muted);
            line-height: 1.48;
            padding: 0.68rem 0.85rem;
            border-radius: var(--wf-radius-sm);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-elevated);
            display: flex;
            gap: 0.5rem;
            align-items: flex-start;
        }

        .wf-tips li::before {
            content: '▸';
            color: var(--wf-accent);
            font-weight: 700;
            flex: 0 0 auto;
            margin-top: 0.04rem;
        }

        /* ─── Getting Started ─── */
        .wf-steps-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.95rem;
        }

        .wf-step-card {
            display: flex;
            flex-direction: column;
            gap: 0.7rem;
            padding: 1.2rem;
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-card);
            box-shadow: var(--wf-shadow-sm);
            min-width: 0;
        }

        .wf-step-head {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .wf-step-num {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-family: var(--wf-font-mono);
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--wf-accent);
            background: var(--wf-accent-soft);
            border: 1px solid var(--wf-accent-border);
            flex: 0 0 auto;
        }

        .wf-step-head h3 {
            margin: 0;
            font-family: var(--wf-font-display);
            font-size: 1.05rem;
            color: var(--wf-text-strong);
        }

        .wf-step-card p {
            margin: 0;
            font-size: 0.88rem;
            color: var(--wf-muted);
        }

        .wf-step-cmd {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            padding: 0.65rem 0.8rem;
            border-radius: 9px;
            background: var(--wf-code-bg);
            border: 1px solid var(--wf-code-border);
            color: #6ee7b7;
            font-family: var(--wf-font-mono);
            font-size: 0.77rem;
            margin-top: auto;
            overflow-x: auto;
        }

        .wf-step-cmd code {
            font-family: inherit;
            white-space: nowrap;
        }

        /* ─── Profiles Table ─── */
        .wf-profiles-card {
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface);
            box-shadow: var(--wf-shadow-sm);
            padding: clamp(1rem, 2.2vw, 1.35rem);
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .wf-profiles-card h3 {
            margin: 0;
            font-family: var(--wf-font-display);
            font-size: 1.12rem;
            color: var(--wf-text-strong);
        }

        .wf-profiles-card > p {
            margin: 0;
            font-size: 0.88rem;
            color: var(--wf-muted);
        }

        .wf-table-wrap {
            overflow-x: auto;
            border-radius: var(--wf-radius-sm);
            border: 1px solid var(--wf-border);
        }

        .wf-table {
            width: 100%;
            min-width: 680px;
            border-collapse: collapse;
            font-size: 0.84rem;
            background: var(--wf-surface-card);
        }

        .wf-table th,
        .wf-table td {
            text-align: left;
            padding: 0.72rem 0.9rem;
            border-bottom: 1px solid var(--wf-border);
            vertical-align: top;
        }

        .wf-table th {
            font-family: var(--wf-font-mono);
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--wf-muted);
            background: var(--wf-surface-elevated);
        }

        .wf-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .wf-table td:first-child {
            font-weight: 600;
            color: var(--wf-text-strong);
        }

        .wf-table td:nth-child(3),
        .wf-table td:nth-child(4) {
            font-family: var(--wf-font-mono);
            font-size: 0.76rem;
            color: var(--wf-muted);
        }

        /* ─── Institutes & Logos ─── */
        .wf-institutes-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .wf-inst-card {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 0.7rem;
            padding: 1.65rem 1.35rem;
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface-card);
            box-shadow: var(--wf-shadow-sm);
            transition: border-color 0.18s ease, transform 0.18s ease;
        }

        .wf-inst-card:hover {
            border-color: var(--wf-accent-border);
            transform: translateY(-2px);
        }

        .wf-inst-emblem {
            width: 68px;
            height: 68px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--wf-accent-soft);
            border: 1px solid var(--wf-accent-border);
            color: var(--wf-accent);
            flex: 0 0 auto;
        }

        .wf-inst-emblem.is-blue {
            background: var(--wf-accent-2-soft);
            border-color: rgba(56, 189, 248, 0.34);
            color: var(--wf-accent-2);
        }

        .wf-inst-emblem.is-violet {
            background: var(--wf-accent-3-soft);
            border-color: rgba(167, 139, 250, 0.34);
            color: var(--wf-accent-3);
        }

        .wf-inst-emblem img {
            width: 46px;
            height: 46px;
            object-fit: contain;
            display: block;
        }

        .wf-inst-card h3 {
            margin: 0;
            font-family: var(--wf-font-display);
            font-size: 1.06rem;
            font-weight: 700;
            line-height: 1.28;
            color: var(--wf-text-strong);
        }

        .wf-inst-card p {
            margin: 0;
            font-size: 0.88rem;
            line-height: 1.56;
            color: var(--wf-muted);
            max-width: 34ch;
        }

        .wf-footer-logo {
            width: 24px;
            height: 24px;
            object-fit: contain;
            border-radius: 50%;
            flex: 0 0 auto;
        }

        /* ─── Footer ─── */
        .wf-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            padding: 1.25rem 1.4rem;
            border-radius: var(--wf-radius);
            border: 1px solid var(--wf-border);
            background: var(--wf-surface);
        }

        .wf-footer-copy {
            margin: 0.3rem 0 0;
            font-size: 0.82rem;
            color: var(--wf-muted);
        }

        .wf-footer-links {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
            font-size: 0.84rem;
            font-weight: 500;
            color: var(--wf-muted);
        }

        .wf-footer-links a:hover {
            color: var(--wf-accent);
        }

        /* ─── Responsive ─── */
        @media (max-width: 1024px) {
            .wf-hero,
            .wf-example-grid,
            .wf-design-grid,
            .wf-steps-grid {
                grid-template-columns: 1fr;
            }

            .wf-bento,
            .wf-cmd-grid,
            .wf-tips {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .wf-arch-pillars {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 900px) {
            .wf-institutes-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 640px) {
            .wf-topbar {
                border-radius: 16px;
                padding: 0.75rem;
            }

            .wf-nav-links {
                width: 100%;
                order: 3;
                justify-content: flex-start;
                border-top: 1px solid var(--wf-border);
                padding-top: 0.5rem;
            }

            .wf-bento,
            .wf-cmd-grid,
            .wf-arch-pillars,
            .wf-tips,
            .wf-stats {
                grid-template-columns: 1fr;
            }

            .wf-hero-actions .wf-btn {
                width: 100%;
            }
        }
    </style>

    <div class="wf-shell">
        {{-- ─── Quick-Jump Bar (in-flow) ─── --}}
        <header class="wf-topbar">
            <a class="wf-brand" href="/">
                <span class="wf-brand-mark" aria-hidden="true">U</span>
                <span>USIM</span>
                <span class="wf-version-pill">{{ t('landing.footer.version_badge') }}</span>
            </a>

            <nav class="wf-nav-links" aria-label="Landing sections">
                <a class="wf-nav-link" href="#whats-new">{{ t('landing.nav.whats_new') }}</a>
                <a class="wf-nav-link" href="#architecture">{{ t('landing.nav.architecture') }}</a>
                <a class="wf-nav-link" href="#design-tools">{{ t('landing.nav.design_tools') }}</a>
                <a class="wf-nav-link" href="#commands">{{ t('landing.nav.commands') }}</a>
                <a class="wf-nav-link" href="#examples">{{ t('landing.nav.examples') }}</a>
                <a class="wf-nav-link" href="#getting-started">{{ t('landing.nav.getting_started') }}</a>
                <a class="wf-nav-link" href="#institutes">{{ t('landing.nav.institutes') }}</a>
            </nav>

            <div class="wf-topbar-actions">
                @if ($showLocalDesignTools)
                    <a class="wf-btn wf-btn-sm wf-btn-ghost" href="/design">{{ t('landing.nav.arch_map') }}</a>
                @endif
                <a class="wf-btn wf-btn-sm wf-btn-primary" href="/">{{ t('landing.nav.open_app') }}</a>
            </div>
        </header>

        {{-- ─── Hero ─── --}}
        <section class="wf-hero" aria-labelledby="wf-hero-title">
            <div class="wf-hero-copy">
                <p class="wf-eyebrow"><span class="wf-pulse-dot" aria-hidden="true"></span>{{ t('landing.badge') }}</p>
                <h1 id="wf-hero-title" class="wf-hero-title">
                    {{ $title ?? t('landing.hero.title') }}
                    <span class="wf-hero-accent">{{ t('landing.hero.subtitle_accent') }}</span>
                </h1>
                <p class="wf-hero-lead">{{ t('landing.lead') }}</p>

                <div class="wf-hero-actions">
                    <a class="wf-btn wf-btn-primary" href="#getting-started">{{ t('landing.hero.cta_start') }}</a>
                    <a class="wf-btn wf-btn-secondary" href="#architecture">{{ t('landing.hero.cta_architecture') }}</a>
                    <a class="wf-btn wf-btn-ghost" href="https://github.com/idei/usim-framework" target="_blank" rel="noopener">{{ t('landing.hero.cta_github') }}</a>
                </div>

                <div class="wf-stats">
                    <div class="wf-stat">
                        <strong>{{ t('landing.hero.stats.version_value') }}</strong>
                        <span>{{ t('landing.hero.stats.version_label') }}</span>
                    </div>
                    <div class="wf-stat">
                        <strong>{{ t('landing.hero.stats.ports_value') }}</strong>
                        <span>{{ t('landing.hero.stats.ports_label') }}</span>
                    </div>
                    <div class="wf-stat">
                        <strong>{{ t('landing.hero.stats.cli_value') }}</strong>
                        <span>{{ t('landing.hero.stats.cli_label') }}</span>
                    </div>
                    <div class="wf-stat">
                        <strong>{{ t('landing.hero.stats.js_value') }}</strong>
                        <span>{{ t('landing.hero.stats.js_label') }}</span>
                    </div>
                </div>
            </div>

            <div class="wf-hero-preview" data-wf-tabs="hero">
                <div class="wf-code-win">
                    <div class="wf-code-head">
                        <div class="wf-code-dots" aria-hidden="true">
                            <span class="d-r"></span>
                            <span class="d-y"></span>
                            <span class="d-g"></span>
                        </div>
                        <div class="wf-code-tabs" role="tablist" aria-label="Hero code preview">
                            <button type="button" class="wf-code-tab is-active" role="tab" aria-selected="true" data-wf-tab="screen">{{ t('landing.hero.tabs.screen') }}</button>
                            <button type="button" class="wf-code-tab" role="tab" aria-selected="false" data-wf-tab="layout">{{ t('landing.hero.tabs.layout') }}</button>
                            <button type="button" class="wf-code-tab" role="tab" aria-selected="false" data-wf-tab="terminal">{{ t('landing.hero.tabs.terminal') }}</button>
                        </div>
                    </div>

                    <div data-wf-panel="screen" role="tabpanel">
                        <pre class="wf-pre"><code><span class="tok-kw">class</span> <span class="tok-cls">OrderOverview</span> <span class="tok-kw">extends</span> <span class="tok-cls">Screen</span>
{
    <span class="tok-kw">public static</span> <span class="tok-cls">Visibility</span> <span class="tok-var">$visibility</span> = <span class="tok-cls">Visibility</span>::AUTHENTICATED;
    <span class="tok-kw">public static array</span> <span class="tok-var">$permissions</span> = [<span class="tok-str">'orders.access'</span>];

    <span class="tok-kw">protected</span> <span class="tok-cls">NewLabel</span> <span class="tok-var">$lbl_status</span>;
    <span class="tok-kw">protected</span> <span class="tok-cls">Input</span> <span class="tok-var">$input_customer</span>;

    <span class="tok-cm">// Auto-loads sibling order-overview.layout.yaml</span>
    <span class="tok-kw">public function</span> <span class="tok-fn">onSaveOrder</span>(<span class="tok-cls">SaveOrderRequest</span> <span class="tok-var">$req</span>): <span class="tok-kw">void</span>
    {
        <span class="tok-var">$this</span>-&gt;service-&gt;<span class="tok-fn">save</span>(<span class="tok-var">$req</span>-&gt;<span class="tok-fn">validated</span>());
        <span class="tok-var">$this</span>-&gt;lbl_status-&gt;<span class="tok-fn">text</span>(<span class="tok-fn">t</span>(<span class="tok-str">'orders.saved'</span>))-&gt;<span class="tok-fn">success</span>();
        <span class="tok-var">$this</span>-&gt;<span class="tok-fn">toast</span>(<span class="tok-fn">t</span>(<span class="tok-str">'orders.saved'</span>), <span class="tok-str">'success'</span>);
    }
}</code></pre>
                    </div>

                    <div data-wf-panel="layout" role="tabpanel" hidden>
                        <pre class="wf-pre"><code><span class="tok-cm"># Sibling: order-overview.layout.yaml</span>
<span class="tok-key">layout</span>: <span class="tok-str">workbench</span>
<span class="tok-key">i18n</span>: <span class="tok-str">auto</span>
<span class="tok-key">refresh</span>:
  <span class="tok-key">on_focus</span>: <span class="tok-flag">true</span>
  <span class="tok-key">topics</span>: [<span class="tok-str">crud.order</span>]

<span class="tok-key">grid</span>:
  <span class="tok-key">cols</span>: [<span class="tok-str">1fr</span>, <span class="tok-str">1fr</span>]
  <span class="tok-key">gap</span>: <span class="tok-flag">16</span>
  <span class="tok-key">children</span>:
    - <span class="tok-key">slot</span>: <span class="tok-str">lbl_status</span>
      <span class="tok-key">span</span>: <span class="tok-flag">2</span>
    - <span class="tok-key">slot</span>: <span class="tok-str">input_customer</span>
      <span class="tok-key">type</span>: <span class="tok-str">input</span>
    - <span class="tok-key">slot</span>: <span class="tok-str">btn_save</span>
      <span class="tok-key">type</span>: <span class="tok-str">button</span>
      <span class="tok-key">action</span>: <span class="tok-str">save_order</span>
      <span class="tok-key">style</span>: <span class="tok-str">primary</span></code></pre>
                    </div>

                    <div data-wf-panel="terminal" role="tabpanel" hidden>
                        <pre class="wf-pre"><code><span class="tok-cm"># 1. Create a Laravel 13+ / PHP 8.5.x USIM project</span>
<span class="tok-cmd">composer create-project idei/usim-project Project</span>
<span class="tok-cmd">cd Project &amp;&amp; php artisan usim:install</span> <span class="tok-flag">--web</span>

<span class="tok-cm"># 2. Generate a live Master-Detail module</span>
<span class="tok-cmd">php artisan usim:crud</span> <span class="tok-flag">--model=Order --jobs --discover</span>

<span class="tok-cm"># 3. Edit visually with WYSIWYG Layout Studio</span>
<span class="tok-cmd">php artisan usim:design</span> <span class="tok-str">Orders/OrderOverview</span>

<span class="tok-cm"># 4. Extend User profile &amp; wire Register + UsersManager</span>
<span class="tok-cmd">php artisan usim:extend user</span> \
  <span class="tok-flag">--fields="cuil:string(13):unique"</span> \
  <span class="tok-flag">--on-register="cuil" --in-users-manager="cuil:readonly"</span></code></pre>
                    </div>
                </div>
            </div>
        </section>

        {{-- ─── What's New (v4.5 – v4.10) ─── --}}
        <section id="whats-new" class="wf-section" aria-labelledby="wf-new-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.whats_new.tag') }}</span>
                <h2 id="wf-new-title" class="wf-section-title">{{ t('landing.whats_new.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.whats_new.lead') }}</p>
            </div>

            <div class="wf-bento">
                <article class="wf-card">
                    <div class="wf-card-top">
                        <span class="wf-icon-box" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18M9 12h12"/></svg>
                        </span>
                        <span class="wf-badge is-accent">{{ t('landing.whats_new.items.studio.version') }}</span>
                    </div>
                    <h3>{{ t('landing.whats_new.items.studio.title') }}</h3>
                    <p>{{ t('landing.whats_new.items.studio.desc') }}</p>
                    <div class="wf-card-meta">{{ t('landing.whats_new.items.studio.meta') }}</div>
                </article>

                <article class="wf-card">
                    <div class="wf-card-top">
                        <span class="wf-icon-box is-blue" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8.59 8.59 15.42 15.42M18 6a3 3 0 1 0 0 6M6 18a3 3 0 1 0 0-6"/></svg>
                        </span>
                        <span class="wf-badge">{{ t('landing.whats_new.items.map.version') }}</span>
                    </div>
                    <h3>{{ t('landing.whats_new.items.map.title') }}</h3>
                    <p>{{ t('landing.whats_new.items.map.desc') }}</p>
                    <div class="wf-card-meta">{{ t('landing.whats_new.items.map.meta') }}</div>
                </article>

                <article class="wf-card">
                    <div class="wf-card-top">
                        <span class="wf-icon-box is-violet" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 2 7l10 5 10-5-10-5Z"/><path d="m2 17 10 5 10-5M2 12l10 5 10-5"/></svg>
                        </span>
                        <span class="wf-badge is-accent">{{ t('landing.whats_new.items.installer.version') }}</span>
                    </div>
                    <h3>{{ t('landing.whats_new.items.installer.title') }}</h3>
                    <p>{{ t('landing.whats_new.items.installer.desc') }}</p>
                    <div class="wf-card-meta">{{ t('landing.whats_new.items.installer.meta') }}</div>
                </article>

                <article class="wf-card">
                    <div class="wf-card-top">
                        <span class="wf-icon-box is-amber" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/></svg>
                        </span>
                        <span class="wf-badge is-accent">{{ t('landing.whats_new.items.evolution.version') }}</span>
                    </div>
                    <h3>{{ t('landing.whats_new.items.evolution.title') }}</h3>
                    <p>{{ t('landing.whats_new.items.evolution.desc') }}</p>
                    <div class="wf-card-meta">{{ t('landing.whats_new.items.evolution.meta') }}</div>
                </article>

                <article class="wf-card">
                    <div class="wf-card-top">
                        <span class="wf-icon-box is-blue" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 14h3M1 9h3M1 14h3"/></svg>
                        </span>
                        <span class="wf-badge">{{ t('landing.whats_new.items.devices.version') }}</span>
                    </div>
                    <h3>{{ t('landing.whats_new.items.devices.title') }}</h3>
                    <p>{{ t('landing.whats_new.items.devices.desc') }}</p>
                    <div class="wf-card-meta">{{ t('landing.whats_new.items.devices.meta') }}</div>
                </article>

                <article class="wf-card">
                    <div class="wf-card-top">
                        <span class="wf-icon-box" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8Z"/></svg>
                        </span>
                        <span class="wf-badge">{{ t('landing.whats_new.items.hexagonal.version') }}</span>
                    </div>
                    <h3>{{ t('landing.whats_new.items.hexagonal.title') }}</h3>
                    <p>{{ t('landing.whats_new.items.hexagonal.desc') }}</p>
                    <div class="wf-card-meta">{{ t('landing.whats_new.items.hexagonal.meta') }}</div>
                </article>
            </div>
        </section>

        {{-- ─── Architecture ─── --}}
        <section id="architecture" class="wf-section" aria-labelledby="wf-arch-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.architecture.tag') }}</span>
                <h2 id="wf-arch-title" class="wf-section-title">{{ t('landing.architecture.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.architecture.lead') }}</p>
            </div>

            <div class="wf-arch-frame">
                <svg class="wf-arch-svg" viewBox="0 0 980 470" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="{{ t('landing.architecture.title') }}">
                    <defs>
                        <marker id="wf-arr" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                            <path d="M 0 1 L 8 5 L 0 9 z" fill="var(--wf-svg-line)"/>
                        </marker>
                        <marker id="wf-arr-acc" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                            <path d="M 0 1 L 8 5 L 0 9 z" fill="var(--wf-accent)"/>
                        </marker>
                    </defs>

                    {{-- Outer background --}}
                    <rect x="1" y="1" width="978" height="468" rx="16" fill="var(--wf-svg-bg)" stroke="var(--wf-border)" stroke-width="1.2"/>

                    {{-- Tier 1: Agnostic Clients --}}
                    <text x="490" y="30" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="11" font-weight="600" letter-spacing="1.4">{{ mb_strtoupper(t('landing.architecture.diagram.clients_title')) }}</text>

                    <g transform="translate(56, 44)">
                        <rect width="268" height="66" rx="12" fill="var(--wf-svg-node)" stroke="var(--wf-accent)" stroke-width="1.5"/>
                        <text x="134" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="14" font-weight="700">{{ t('landing.architecture.diagram.web_client') }}</text>
                        <text x="134" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="10.5">{{ t('landing.architecture.diagram.web_sub') }}</text>
                    </g>

                    <g transform="translate(356, 44)">
                        <rect width="268" height="66" rx="12" fill="var(--wf-svg-node)" stroke="var(--wf-accent-2)" stroke-width="1.5"/>
                        <text x="134" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="14" font-weight="700">{{ t('landing.architecture.diagram.headless_client') }}</text>
                        <text x="134" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="10.5">{{ t('landing.architecture.diagram.headless_sub') }}</text>
                    </g>

                    <g transform="translate(656, 44)">
                        <rect width="268" height="66" rx="12" fill="var(--wf-svg-node)" stroke="var(--wf-accent-3)" stroke-width="1.5"/>
                        <text x="134" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="14" font-weight="700">{{ t('landing.architecture.diagram.ai_client') }}</text>
                        <text x="134" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="10.5">{{ t('landing.architecture.diagram.ai_sub') }}</text>
                    </g>

                    {{-- Arrows: Clients <-> Protocol --}}
                    <line x1="190" y1="112" x2="190" y2="146" stroke="var(--wf-accent)" stroke-width="1.6" marker-start="url(#wf-arr-acc)" marker-end="url(#wf-arr-acc)"/>
                    <line x1="490" y1="112" x2="490" y2="146" stroke="var(--wf-accent)" stroke-width="1.6" marker-start="url(#wf-arr-acc)" marker-end="url(#wf-arr-acc)"/>
                    <line x1="790" y1="112" x2="790" y2="146" stroke="var(--wf-accent)" stroke-width="1.6" marker-start="url(#wf-arr-acc)" marker-end="url(#wf-arr-acc)"/>

                    {{-- Tier 2: SDUI Contract Strip --}}
                    <g transform="translate(56, 150)">
                        <rect width="868" height="58" rx="12" fill="var(--wf-svg-pill)" stroke="var(--wf-accent)" stroke-width="1.4" stroke-dasharray="6 4"/>
                        <text x="434" y="25" text-anchor="middle" fill="var(--wf-accent)" font-family="Space Grotesk, sans-serif" font-size="13.5" font-weight="700">{{ t('landing.architecture.diagram.protocol_badge') }}</text>
                        <text x="434" y="44" text-anchor="middle" fill="var(--wf-text)" font-family="JetBrains Mono, monospace" font-size="10.5">{{ t('landing.architecture.diagram.protocol_sub') }}</text>
                    </g>

                    {{-- Arrow: Protocol <-> Core --}}
                    <line x1="490" y1="210" x2="490" y2="242" stroke="var(--wf-svg-line)" stroke-width="1.8" marker-start="url(#wf-arr)" marker-end="url(#wf-arr)"/>

                    {{-- Tier 3: 5-Layer Backend Pipeline --}}
                    <g transform="translate(32, 246)">
                        <rect width="916" height="128" rx="14" fill="var(--wf-svg-node-alt)" stroke="var(--wf-border-strong)" stroke-width="1.3"/>
                        <text x="20" y="24" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="10.5" font-weight="600" letter-spacing="1">{{ mb_strtoupper(t('landing.architecture.diagram.core_label')) }}</text>

                        {{-- Layer 1 --}}
                        <g transform="translate(18, 40)">
                            <rect width="154" height="68" rx="10" fill="var(--wf-svg-node)" stroke="var(--wf-accent)" stroke-width="1.4"/>
                            <text x="77" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="12.5" font-weight="700">{{ t('landing.architecture.diagram.layer_1') }}</text>
                            <text x="77" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="9.5">{{ t('landing.architecture.diagram.layer_1_sub') }}</text>
                        </g>
                        <line x1="175" y1="74" x2="195" y2="74" stroke="var(--wf-svg-line)" stroke-width="1.6" marker-end="url(#wf-arr)"/>

                        {{-- Layer 2 --}}
                        <g transform="translate(199, 40)">
                            <rect width="154" height="68" rx="10" fill="var(--wf-svg-node)" stroke="var(--wf-accent-2)" stroke-width="1.4"/>
                            <text x="77" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="12.5" font-weight="700">{{ t('landing.architecture.diagram.layer_2') }}</text>
                            <text x="77" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="9.5">{{ t('landing.architecture.diagram.layer_2_sub') }}</text>
                        </g>
                        <line x1="356" y1="74" x2="376" y2="74" stroke="var(--wf-svg-line)" stroke-width="1.6" marker-end="url(#wf-arr)"/>

                        {{-- Layer 3 --}}
                        <g transform="translate(380, 40)">
                            <rect width="154" height="68" rx="10" fill="var(--wf-svg-node)" stroke="var(--wf-accent-3)" stroke-width="1.4"/>
                            <text x="77" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="12.5" font-weight="700">{{ t('landing.architecture.diagram.layer_3') }}</text>
                            <text x="77" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="9.5">{{ t('landing.architecture.diagram.layer_3_sub') }}</text>
                        </g>
                        <line x1="537" y1="74" x2="557" y2="74" stroke="var(--wf-svg-line)" stroke-width="1.6" marker-end="url(#wf-arr)"/>

                        {{-- Layer 4 --}}
                        <g transform="translate(561, 40)">
                            <rect width="154" height="68" rx="10" fill="var(--wf-svg-node)" stroke="var(--wf-warn)" stroke-width="1.4"/>
                            <text x="77" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="12.5" font-weight="700">{{ t('landing.architecture.diagram.layer_4') }}</text>
                            <text x="77" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="9.5">{{ t('landing.architecture.diagram.layer_4_sub') }}</text>
                        </g>
                        <line x1="718" y1="74" x2="738" y2="74" stroke="var(--wf-svg-line)" stroke-width="1.6" marker-end="url(#wf-arr)"/>

                        {{-- Layer 5 --}}
                        <g transform="translate(742, 40)">
                            <rect width="154" height="68" rx="10" fill="var(--wf-svg-node)" stroke="var(--wf-accent)" stroke-width="1.4"/>
                            <text x="77" y="29" text-anchor="middle" fill="var(--wf-text-strong)" font-family="Space Grotesk, sans-serif" font-size="12.5" font-weight="700">{{ t('landing.architecture.diagram.layer_5') }}</text>
                            <text x="77" y="49" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="9.5">{{ t('landing.architecture.diagram.layer_5_sub') }}</text>
                        </g>
                    </g>

                    {{-- Dashed link to Local Tooling --}}
                    <line x1="490" y1="376" x2="490" y2="394" stroke="var(--wf-svg-line)" stroke-width="1.4" stroke-dasharray="4 3"/>

                    {{-- Tier 4: Local-Only Visual Tooling --}}
                    <g transform="translate(56, 396)">
                        <rect width="868" height="54" rx="12" fill="var(--wf-svg-node)" stroke="var(--wf-border-strong)" stroke-width="1.2"/>
                        <text x="434" y="22" text-anchor="middle" fill="var(--wf-accent-2)" font-family="Space Grotesk, sans-serif" font-size="12" font-weight="700">{{ t('landing.architecture.diagram.tooling_title') }}</text>
                        <text x="434" y="40" text-anchor="middle" fill="var(--wf-muted)" font-family="JetBrains Mono, monospace" font-size="10">{{ t('landing.architecture.diagram.tooling_items') }}</text>
                    </g>
                </svg>
            </div>

            <div class="wf-arch-pillars">
                @foreach (['vendor_first', 'hexagonal', 'live_refresh', 'runtime'] as $pillarKey)
                    <article class="wf-card">
                        <span class="wf-badge is-accent" style="align-self:flex-start">{{ t("landing.architecture.pillars.{$pillarKey}.badge") }}</span>
                        <h3>{{ t("landing.architecture.pillars.{$pillarKey}.title") }}</h3>
                        <p>{{ t("landing.architecture.pillars.{$pillarKey}.desc") }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- ─── Screen Design Tools Showcase ─── --}}
        <section id="design-tools" class="wf-section" aria-labelledby="wf-dt-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.design_tools.tag') }}</span>
                <h2 id="wf-dt-title" class="wf-section-title">{{ t('landing.design_tools.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.design_tools.lead') }}</p>
                <span class="wf-local-note">{{ t('landing.design_tools.local_note') }}</span>
            </div>

            <div class="wf-tabs-shell" data-wf-tabs="design-tools">
                <div class="wf-tab-strip" role="tablist" aria-label="Screen design tools">
                    @foreach (['studio', 'overlay', 'map', 'modeler'] as $idx => $dtKey)
                        <button
                            type="button"
                            class="wf-tab-btn{{ $idx === 0 ? ' is-active' : '' }}"
                            data-wf-tab="{{ $dtKey }}"
                            role="tab"
                            aria-selected="{{ $idx === 0 ? 'true' : 'false' }}"
                        >{{ t("landing.design_tools.tabs.{$dtKey}.tab_label") }}</button>
                    @endforeach
                </div>

                {{-- Tab 1: Layout Studio --}}
                <div class="wf-example-panel" data-wf-panel="studio" role="tabpanel">
                    <div class="wf-design-top">
                        <div class="wf-example-meta">
                            <span class="wf-badge is-accent">{{ t('landing.design_tools.tabs.studio.badge') }}</span>
                            <h3>{{ t('landing.design_tools.tabs.studio.title') }}</h3>
                            <p>{{ t('landing.design_tools.tabs.studio.desc') }}</p>
                        </div>
                        @if ($showLocalDesignTools)
                            <a class="wf-btn wf-btn-sm wf-btn-primary" href="/_usim/design">{{ t('landing.design_tools.tabs.studio.cta') }}</a>
                        @endif
                    </div>

                    <div class="wf-design-grid">
                        <div class="wf-mockup" aria-hidden="true">
                            <div class="wf-mockup-bar">
                                <span>{{ t('landing.design_tools.tabs.studio.mockup_label') }}</span>
                                <span class="wf-mockup-pill">WYSIWYG</span>
                            </div>
                            <div class="wf-mockup-body">
                                <div class="wf-mockup-pane">
                                    <strong>Palette</strong>
                                    <span class="wf-mockup-pill is-blue">NewLabel</span>
                                    <span class="wf-mockup-pill is-blue">Input</span>
                                    <span class="wf-mockup-pill is-blue">Button</span>
                                    <span class="wf-mockup-pill is-violet">CardGrid</span>
                                </div>
                                <div class="wf-mockup-pane">
                                    <strong>Canvas (grid 1fr 1fr)</strong>
                                    <div class="wf-mockup-canvas-box"></div>
                                    <div class="wf-mockup-canvas-box"></div>
                                    <div class="wf-mockup-canvas-box is-primary"></div>
                                    <span class="wf-mockup-pill">Desktop · Tablet · Mobile</span>
                                </div>
                                <div class="wf-mockup-pane">
                                    <strong>Inspector</strong>
                                    <span>slot: btn_save</span>
                                    <span>span: 1</span>
                                    <span>i18n: auto</span>
                                    <span class="wf-mockup-pill is-amber">Diff &amp; Save</span>
                                </div>
                            </div>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.design_tools.tabs.studio.code_title') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-dt-1" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-dt-1"><code><span class="tok-cm"># List app + read-only vendor screens</span>
<span class="tok-cmd">php artisan usim:design</span> <span class="tok-flag">--list --vendor</span>

<span class="tok-cm"># Scaffold a new workspace screen &amp; open it</span>
<span class="tok-cmd">php artisan usim:design</span> <span class="tok-str">Orders/OrderSummary</span> \
  <span class="tok-flag">--new --type=workspace --request --i18n</span>

<span class="tok-cm"># Roll back the most recent visual save (LIFO)</span>
<span class="tok-cmd">php artisan usim:design</span> <span class="tok-flag">--undo</span></code></pre>
                        </div>
                    </div>

                    <ul class="wf-tips">
                        @foreach ((array) __('landing.design_tools.tabs.studio.highlights') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 2: In-App Overlay --}}
                <div class="wf-example-panel" data-wf-panel="overlay" role="tabpanel" hidden>
                    <div class="wf-design-top">
                        <div class="wf-example-meta">
                            <span class="wf-badge is-accent">{{ t('landing.design_tools.tabs.overlay.badge') }}</span>
                            <h3>{{ t('landing.design_tools.tabs.overlay.title') }}</h3>
                            <p>{{ t('landing.design_tools.tabs.overlay.desc') }}</p>
                        </div>
                        @if ($showLocalDesignTools)
                            <a class="wf-btn wf-btn-sm wf-btn-primary" href="/?usim_design=1">{{ t('landing.design_tools.tabs.overlay.cta') }}</a>
                        @endif
                    </div>

                    <div class="wf-design-grid">
                        <div class="wf-mockup" aria-hidden="true">
                            <div class="wf-mockup-bar">
                                <span>{{ t('landing.design_tools.tabs.overlay.mockup_label') }}</span>
                                <span class="wf-mockup-pill is-amber">local-only</span>
                            </div>
                            <div class="wf-mockup-body is-two">
                                <div class="wf-mockup-pane">
                                    <strong>Active Screen (isolated IDs)</strong>
                                    <div class="wf-mockup-canvas-box"></div>
                                    <div class="wf-mockup-canvas-box is-primary"></div>
                                    <div class="wf-mockup-row">
                                        <span class="wf-mockup-pill">F2 Edit text</span>
                                        <span class="wf-mockup-pill is-blue">Click → IDE</span>
                                    </div>
                                </div>
                                <div class="wf-mockup-pane">
                                    <strong>Docked Overlay</strong>
                                    <span class="wf-mockup-pill is-violet">Extend in App</span>
                                    <span>Outline · Inspector</span>
                                    <span>Undo / Redo / Rollback</span>
                                    <span class="wf-mockup-pill">lang/{es,en}</span>
                                </div>
                            </div>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.design_tools.tabs.overlay.code_title') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-dt-2" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-dt-2"><code><span class="tok-cm"># Auto-enabled in APP_ENV=local (never in production)</span>
<span class="tok-key">USIM_DESIGN_OVERLAY</span>=<span class="tok-flag">true</span>
<span class="tok-key">USIM_DESIGN_EDITOR</span>=<span class="tok-str">vscode</span>
<span class="tok-key">USIM_DESIGN_OPEN_MODE</span>=<span class="tok-str">auto</span>

<span class="tok-cm"># Shortcuts while browsing your local app:</span>
<span class="tok-cm"># Alt+Shift+D  → Toggle docked designer overlay</span>
<span class="tok-cm"># F2           → Edit translation string inline</span>
<span class="tok-cm"># ?usim_design=1 → Open overlay directly on load</span></code></pre>
                        </div>
                    </div>

                    <ul class="wf-tips">
                        @foreach ((array) __('landing.design_tools.tabs.overlay.highlights') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 3: Architecture Map --}}
                <div class="wf-example-panel" data-wf-panel="map" role="tabpanel" hidden>
                    <div class="wf-design-top">
                        <div class="wf-example-meta">
                            <span class="wf-badge is-accent">{{ t('landing.design_tools.tabs.map.badge') }}</span>
                            <h3>{{ t('landing.design_tools.tabs.map.title') }}</h3>
                            <p>{{ t('landing.design_tools.tabs.map.desc') }}</p>
                        </div>
                        @if ($showLocalDesignTools)
                            <a class="wf-btn wf-btn-sm wf-btn-primary" href="/design">{{ t('landing.design_tools.tabs.map.cta') }}</a>
                        @endif
                    </div>

                    <div class="wf-design-grid">
                        <div class="wf-mockup" aria-hidden="true">
                            <div class="wf-mockup-bar">
                                <span>{{ t('landing.design_tools.tabs.map.mockup_label') }}</span>
                                <span class="wf-mockup-pill is-blue">Snap 24px</span>
                            </div>
                            <div class="wf-mockup-body is-stack">
                                <div class="wf-mockup-pane">
                                    <strong>5-Layer Swimlanes</strong>
                                    <div class="wf-mockup-row">
                                        <span class="wf-mockup-pill">1. Screen</span>
                                        <span class="wf-mockup-pill is-blue">2. UIRequest</span>
                                        <span class="wf-mockup-pill is-violet">3. Service</span>
                                        <span class="wf-mockup-pill is-amber">4. Repo</span>
                                        <span class="wf-mockup-pill">5. Store</span>
                                    </div>
                                </div>
                                <div class="wf-mockup-pane">
                                    <strong>Signals &amp; Contracts</strong>
                                    <div class="wf-mockup-row">
                                        <span class="wf-mockup-pill is-blue">DTOs</span>
                                        <span class="wf-mockup-pill is-violet">DI Providers</span>
                                        <span class="wf-mockup-pill is-amber">Layer Skip Lint</span>
                                        <span class="wf-mockup-pill">Vendor: Hidden</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.design_tools.tabs.map.code_title') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-dt-3" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-dt-3"><code><span class="tok-cm"># Auto-saved positions, view mode &amp; edge ports</span>
<span class="tok-key">view</span>:
  <span class="tok-key">perspective</span>: <span class="tok-str">layered</span>   <span class="tok-cm"># layered | flow | slice | free</span>
  <span class="tok-key">vendor_mode</span>: <span class="tok-str">hidden</span>    <span class="tok-cm"># hidden | referenced | all</span>
  <span class="tok-key">show_testing</span>: <span class="tok-flag">false</span>
<span class="tok-key">nodes</span>:
  <span class="tok-key">App\UI\Screens\Home</span>: { <span class="tok-key">x</span>: <span class="tok-flag">120</span>, <span class="tok-key">y</span>: <span class="tok-flag">96</span> }</code></pre>
                        </div>
                    </div>

                    <ul class="wf-tips">
                        @foreach ((array) __('landing.design_tools.tabs.map.highlights') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 4: Web Modeler --}}
                <div class="wf-example-panel" data-wf-panel="modeler" role="tabpanel" hidden>
                    <div class="wf-design-top">
                        <div class="wf-example-meta">
                            <span class="wf-badge is-accent">{{ t('landing.design_tools.tabs.modeler.badge') }}</span>
                            <h3>{{ t('landing.design_tools.tabs.modeler.title') }}</h3>
                            <p>{{ t('landing.design_tools.tabs.modeler.desc') }}</p>
                        </div>
                        @if ($showLocalDesignTools)
                            <a class="wf-btn wf-btn-sm wf-btn-primary" href="/_usim/install?mode=day2">{{ t('landing.design_tools.tabs.modeler.cta') }}</a>
                        @endif
                    </div>

                    <div class="wf-design-grid">
                        <div class="wf-mockup" aria-hidden="true">
                            <div class="wf-mockup-bar">
                                <span>{{ t('landing.design_tools.tabs.modeler.mockup_label') }}</span>
                                <span class="wf-mockup-pill">Day-0 / Day-2</span>
                            </div>
                            <div class="wf-mockup-body is-two">
                                <div class="wf-mockup-pane">
                                    <strong>Actors &amp; Use-Cases UML</strong>
                                    <div class="wf-mockup-row">
                                        <span class="wf-mockup-pill is-blue">Actor: Admin</span>
                                        <span class="wf-mockup-pill is-violet">IoT Sensor</span>
                                        <span class="wf-mockup-pill is-amber">Personal VR</span>
                                    </div>
                                    <div class="wf-mockup-canvas-box is-primary"></div>
                                    <span>Scoped delegation + Registered gate</span>
                                </div>
                                <div class="wf-mockup-pane">
                                    <strong>Inspector &amp; Export</strong>
                                    <span>4 archetype presets</span>
                                    <span>Permission matrix</span>
                                    <span>Live .env preview</span>
                                    <span class="wf-mockup-pill">CLI command</span>
                                </div>
                            </div>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.design_tools.tabs.modeler.code_title') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-dt-4" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-dt-4"><code><span class="tok-cm"># Launch interactive Web Installer &amp; UML modeler</span>
<span class="tok-cmd">php artisan usim:install</span> <span class="tok-flag">--web</span>

<span class="tok-cm"># Exported CLI equivalent for CI/CD:</span>
<span class="tok-cmd">php artisan usim:install</span> \
  <span class="tok-flag">--user-mode=collaborative --with-username</span> \
  <span class="tok-flag">--with-devices --with-personal-devices</span> \
  <span class="tok-flag">--roles="editor:articles.edit+home.access"</span></code></pre>
                        </div>
                    </div>

                    <ul class="wf-tips">
                        @foreach ((array) __('landing.design_tools.tabs.modeler.highlights') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>

        {{-- ─── Artisan CLI Commands ─── --}}
        <section id="commands" class="wf-section" aria-labelledby="wf-cmd-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.commands.tag') }}</span>
                <h2 id="wf-cmd-title" class="wf-section-title">{{ t('landing.commands.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.commands.lead') }}</p>
            </div>

            <div class="wf-filter-bar" role="tablist" aria-label="Command categories">
                @foreach (['all', 'setup', 'scaffold', 'evolution', 'sync'] as $filterKey)
                    <button
                        type="button"
                        class="wf-filter-btn{{ $filterKey === 'all' ? ' is-active' : '' }}"
                        data-cmd-filter="{{ $filterKey }}"
                        role="tab"
                        aria-selected="{{ $filterKey === 'all' ? 'true' : 'false' }}"
                    >{{ t("landing.commands.filters.{$filterKey}") }}</button>
                @endforeach
            </div>

            <div class="wf-cmd-grid">
                @php
                    $cmdKeys = ['install', 'design', 'screen', 'crud', 'field', 'extend', 'jobs', 'dto_request', 'discover_sync'];
                @endphp
                @foreach ($cmdKeys as $cmdKey)
                    @php
                        $cmdCategory = t("landing.commands.items.{$cmdKey}.category");
                        $cmdSnippet = t("landing.commands.items.{$cmdKey}.snippet");
                    @endphp
                    <article class="wf-cmd-card" data-cmd-cat="{{ $cmdCategory }}">
                        <div class="wf-cmd-card-head">
                            <span class="wf-cmd-name">{{ t("landing.commands.items.{$cmdKey}.name") }}</span>
                            <span class="wf-badge is-accent">{{ t("landing.commands.items.{$cmdKey}.badge") }}</span>
                        </div>
                        <p class="wf-cmd-summary">{{ t("landing.commands.items.{$cmdKey}.summary") }}</p>
                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">$ artisan</span>
                                <button
                                    type="button"
                                    class="wf-copy-btn"
                                    data-copy="{{ $cmdSnippet }}"
                                    data-copy-label="{{ t('landing.commands.copy') }}"
                                    data-copied-label="{{ t('landing.commands.copied') }}"
                                >{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre"><code>{{ $cmdSnippet }}</code></pre>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- ─── Practical Examples ─── --}}
        <section id="examples" class="wf-section" aria-labelledby="wf-ex-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.examples.tag') }}</span>
                <h2 id="wf-ex-title" class="wf-section-title">{{ t('landing.examples.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.examples.lead') }}</p>
            </div>

            <div class="wf-tabs-shell" data-wf-tabs="examples">
                <div class="wf-tab-strip" role="tablist" aria-label="Code examples">
                    @foreach (['declarative', 'crud_field', 'user_extend', 'jobs_realtime', 'hexagonal_iot'] as $idx => $exKey)
                        <button
                            type="button"
                            class="wf-tab-btn{{ $idx === 0 ? ' is-active' : '' }}"
                            data-wf-tab="{{ $exKey }}"
                            role="tab"
                            aria-selected="{{ $idx === 0 ? 'true' : 'false' }}"
                        >{{ t("landing.examples.tabs.{$exKey}.tab_label") }}</button>
                    @endforeach
                </div>

                {{-- Tab 1: Declarative Screen + YAML --}}
                <div class="wf-example-panel" data-wf-panel="declarative" role="tabpanel">
                    <div class="wf-example-meta">
                        <span class="wf-badge is-accent">{{ t('landing.examples.tabs.declarative.badge') }}</span>
                        <h3>{{ t('landing.examples.tabs.declarative.title') }}</h3>
                        <p>{{ t('landing.examples.tabs.declarative.desc') }}</p>
                    </div>
                    <div class="wf-example-grid">
                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.declarative.file_left') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-1a" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-1a"><code><span class="tok-kw">namespace</span> App\UI\Screens\Orders;

<span class="tok-kw">class</span> <span class="tok-cls">OrderSummary</span> <span class="tok-kw">extends</span> <span class="tok-cls">Screen</span>
{
    <span class="tok-kw">public static</span> <span class="tok-cls">Visibility</span> <span class="tok-var">$visibility</span> = <span class="tok-cls">Visibility</span>::AUTHENTICATED;
    <span class="tok-kw">public static array</span> <span class="tok-var">$permissions</span> = [<span class="tok-str">'orders.access'</span>];

    <span class="tok-kw">protected</span> <span class="tok-cls">NewLabel</span> <span class="tok-var">$lbl_total</span>;
    <span class="tok-kw">protected</span> <span class="tok-cls">Input</span> <span class="tok-var">$input_note</span>;

    <span class="tok-cm">// Auto-loads sibling order-summary.layout.yaml</span>
    <span class="tok-kw">public function</span> <span class="tok-fn">onApprove</span>(<span class="tok-cls">ApproveOrderRequest</span> <span class="tok-var">$req</span>): <span class="tok-kw">void</span>
    {
        <span class="tok-var">$this</span>-&gt;service-&gt;<span class="tok-fn">approve</span>(<span class="tok-var">$req</span>-&gt;<span class="tok-fn">note</span>());
        <span class="tok-var">$this</span>-&gt;lbl_total-&gt;<span class="tok-fn">text</span>(<span class="tok-fn">t</span>(<span class="tok-str">'screens.orders.approved'</span>));
        <span class="tok-var">$this</span>-&gt;<span class="tok-fn">toast</span>(<span class="tok-fn">t</span>(<span class="tok-str">'screens.orders.approved'</span>), <span class="tok-str">'success'</span>);
    }
}</code></pre>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.declarative.file_right') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-1b" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-1b"><code><span class="tok-key">layout</span>: <span class="tok-str">workbench</span>
<span class="tok-key">i18n</span>: <span class="tok-str">auto</span>

<span class="tok-key">slots</span>:
  <span class="tok-key">top_bar</span>:
    <span class="tok-key">children</span>:
      - <span class="tok-key">slot</span>: <span class="tok-str">lbl_total</span>
        <span class="tok-key">type</span>: <span class="tok-str">new_label</span>
        <span class="tok-key">style</span>: <span class="tok-str">h2</span>

<span class="tok-key">grid</span>:
  <span class="tok-key">cols</span>: [<span class="tok-str">1fr</span>, <span class="tok-str">auto</span>]
  <span class="tok-key">gap</span>: <span class="tok-flag">16</span>
  <span class="tok-key">padding</span>: <span class="tok-flag">24</span>
  <span class="tok-key">children</span>:
    - <span class="tok-key">slot</span>: <span class="tok-str">input_note</span>
      <span class="tok-key">type</span>: <span class="tok-str">input</span>
    - <span class="tok-key">slot</span>: <span class="tok-str">btn_approve</span>
      <span class="tok-key">type</span>: <span class="tok-str">button</span>
      <span class="tok-key">action</span>: <span class="tok-str">approve</span>
      <span class="tok-key">style</span>: <span class="tok-str">primary</span></code></pre>
                        </div>
                    </div>
                    <ul class="wf-tips">
                        @foreach ((array) __('landing.examples.tabs.declarative.tips') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 2: Master-Detail CRUD + usim:field --}}
                <div class="wf-example-panel" data-wf-panel="crud_field" role="tabpanel" hidden>
                    <div class="wf-example-meta">
                        <span class="wf-badge is-accent">{{ t('landing.examples.tabs.crud_field.badge') }}</span>
                        <h3>{{ t('landing.examples.tabs.crud_field.title') }}</h3>
                        <p>{{ t('landing.examples.tabs.crud_field.desc') }}</p>
                    </div>
                    <div class="wf-example-grid">
                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.crud_field.file_left') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-2a" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-2a"><code><span class="tok-cm"># 1. Scaffold Master-Detail from an Eloquent Model</span>
<span class="tok-cmd">php artisan usim:crud</span> <span class="tok-flag">--model=Project --list=grid --poll=15 --discover</span>

<span class="tok-cm"># 2. Or prototype with zero SQL (json / session / memory)</span>
<span class="tok-cmd">php artisan usim:crud</span> <span class="tok-str">Catalog/ProductManager</span> \
  <span class="tok-flag">--with-stack=json</span> \
  <span class="tok-flag">--fields="image:image_1_1?,sku:string,name:string,price:float"</span> \
  <span class="tok-flag">--discover</span>

<span class="tok-cm"># 3. Day-2 field evolution across every layer + migration</span>
<span class="tok-cmd">php artisan usim:field add</span> <span class="tok-str">Catalog/ProductManager</span> \
  <span class="tok-str">"barcode:string?,weight:float?"</span> <span class="tok-flag">--after=sku --migration</span>

<span class="tok-cmd">php artisan usim:field list</span> <span class="tok-str">Catalog/ProductManager</span>
<span class="tok-cmd">php artisan usim:field</span> <span class="tok-flag">--undo</span></code></pre>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.crud_field.file_right') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-2b" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-2b"><code><span class="tok-kw">class</span> <span class="tok-cls">Project</span> <span class="tok-kw">extends</span> <span class="tok-cls">Model</span>
{
    <span class="tok-kw">protected</span> <span class="tok-var">$fillable</span> = [<span class="tok-str">'name'</span>, <span class="tok-str">'status'</span>, <span class="tok-str">'owner_id'</span>];

    <span class="tok-kw">protected function</span> <span class="tok-fn">casts</span>(): <span class="tok-kw">array</span>
    {
        <span class="tok-kw">return</span> [<span class="tok-str">'status'</span> =&gt; <span class="tok-cls">ProjectStatus</span>::<span class="tok-kw">class</span>];
    }

    <span class="tok-cm">// Auto-scaffolded as Select dropdown</span>
    <span class="tok-kw">public function</span> <span class="tok-fn">owner</span>(): <span class="tok-cls">BelongsTo</span>
    {
        <span class="tok-kw">return</span> <span class="tok-var">$this</span>-&gt;<span class="tok-fn">belongsTo</span>(<span class="tok-cls">User</span>::<span class="tok-kw">class</span>, <span class="tok-str">'owner_id'</span>);
    }

    <span class="tok-cm">// Auto-scaffolded as ItemList + sync()</span>
    <span class="tok-kw">public function</span> <span class="tok-fn">members</span>(): <span class="tok-cls">BelongsToMany</span>
    {
        <span class="tok-kw">return</span> <span class="tok-var">$this</span>-&gt;<span class="tok-fn">belongsToMany</span>(<span class="tok-cls">User</span>::<span class="tok-kw">class</span>, <span class="tok-str">'project_user'</span>);
    }
}</code></pre>
                        </div>
                    </div>
                    <ul class="wf-tips">
                        @foreach ((array) __('landing.examples.tabs.crud_field.tips') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 3: User Extension v4.10 + OTP Test --}}
                <div class="wf-example-panel" data-wf-panel="user_extend" role="tabpanel" hidden>
                    <div class="wf-example-meta">
                        <span class="wf-badge is-accent">{{ t('landing.examples.tabs.user_extend.badge') }}</span>
                        <h3>{{ t('landing.examples.tabs.user_extend.title') }}</h3>
                        <p>{{ t('landing.examples.tabs.user_extend.desc') }}</p>
                    </div>
                    <div class="wf-example-grid">
                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.user_extend.file_left') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-3a" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-3a"><code><span class="tok-cm"># Atomic 1:1 user profile + Register + UsersManager + Request + Tests</span>
<span class="tok-cmd">php artisan usim:extend user</span> \
  <span class="tok-flag">--fields="cuil:string(13):unique,birth_date:date?"</span> \
  <span class="tok-flag">--on-register="cuil"</span> \
  <span class="tok-flag">--in-users-manager="cuil:readonly"</span> \
  <span class="tok-flag">--with-request --test --discover</span>

<span class="tok-cm"># Day-2: wire more profile fields later</span>
<span class="tok-cmd">php artisan usim:extend</span> <span class="tok-str">auth:register</span> <span class="tok-flag">--profile-fields="cuil" --test</span>
<span class="tok-cmd">php artisan usim:extend</span> <span class="tok-str">admin:users-manager</span> <span class="tok-flag">--profile-fields="cuil:readonly"</span>

<span class="tok-cm"># Single atomic LIFO rollback if needed</span>
<span class="tok-cmd">php artisan usim:extend</span> <span class="tok-flag">--undo</span></code></pre>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.user_extend.file_right') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-3b" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-3b"><code><span class="tok-fn">it</span>(<span class="tok-str">'registers a user with unique CUIL and inline OTP'</span>, <span class="tok-kw">function</span> () {
    <span class="tok-cls">Mail</span>::<span class="tok-fn">fake</span>();

    <span class="tok-var">$ui</span> = <span class="tok-fn">uiScenario</span>(<span class="tok-var">$this</span>, <span class="tok-cls">Register</span>::<span class="tok-kw">class</span>);

    <span class="tok-cm">// One-line OTP verification helper (v4.10.0)</span>
    <span class="tok-var">$ui</span>-&gt;<span class="tok-fn">verifyEmail</span>(<span class="tok-str">'input_email'</span>, <span class="tok-str">'ana@example.com'</span>);

    <span class="tok-var">$ui</span>-&gt;<span class="tok-fn">action</span>(<span class="tok-str">'btn_register'</span>, <span class="tok-str">'register'</span>, [
        <span class="tok-str">'name'</span> =&gt; <span class="tok-str">'Ana Perez'</span>,
        <span class="tok-str">'cuil'</span> =&gt; <span class="tok-str">'27-30111222-9'</span>,
        <span class="tok-str">'password'</span> =&gt; <span class="tok-str">'SecurePass!9'</span>,
        <span class="tok-str">'password_confirmation'</span> =&gt; <span class="tok-str">'SecurePass!9'</span>,
    ])-&gt;<span class="tok-fn">assertOk</span>();

    <span class="tok-var">$ui</span>-&gt;<span class="tok-fn">assertNoIssues</span>();
});</code></pre>
                        </div>
                    </div>
                    <ul class="wf-tips">
                        @foreach ((array) __('landing.examples.tabs.user_extend.tips') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 4: Jobs + Live Refresh --}}
                <div class="wf-example-panel" data-wf-panel="jobs_realtime" role="tabpanel" hidden>
                    <div class="wf-example-meta">
                        <span class="wf-badge is-accent">{{ t('landing.examples.tabs.jobs_realtime.badge') }}</span>
                        <h3>{{ t('landing.examples.tabs.jobs_realtime.title') }}</h3>
                        <p>{{ t('landing.examples.tabs.jobs_realtime.desc') }}</p>
                    </div>
                    <div class="wf-example-grid">
                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.jobs_realtime.file_left') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-4a" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-4a"><code><span class="tok-kw">class</span> <span class="tok-cls">GenerateBlogCoverJob</span> <span class="tok-kw">implements</span> <span class="tok-cls">ShouldQueue</span>
{
    <span class="tok-kw">use</span> <span class="tok-cls">Dispatchable</span>, <span class="tok-cls">Queueable</span>, <span class="tok-cls">TracksUsimJob</span>;

    <span class="tok-kw">public function</span> <span class="tok-fn">handle</span>(<span class="tok-cls">UsimJobTracker</span> <span class="tok-var">$tracker</span>): <span class="tok-kw">void</span>
    {
        <span class="tok-var">$tracker</span>-&gt;<span class="tok-fn">progress</span>(<span class="tok-var">$this</span>-&gt;usimJobId, <span class="tok-flag">40</span>, <span class="tok-str">'Generating image...'</span>);
        <span class="tok-cm">// Run Laravel 13 AI task or heavy processing...</span>
        <span class="tok-var">$tracker</span>-&gt;<span class="tok-fn">complete</span>(<span class="tok-var">$this</span>-&gt;usimJobId, [<span class="tok-str">'status'</span> =&gt; <span class="tok-str">'ready'</span>]);
    }
}</code></pre>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.jobs_realtime.file_right') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-4b" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-4b"><code><span class="tok-cm"># Progressive live refresh (on_focus + topics + polling)</span>
<span class="tok-key">refresh</span>:
  <span class="tok-key">interval</span>: <span class="tok-flag">15</span>
  <span class="tok-key">on_focus</span>: <span class="tok-flag">true</span>
  <span class="tok-key">pause_when_hidden</span>: <span class="tok-flag">true</span>
  <span class="tok-key">topics</span>:
    - <span class="tok-str">crud.blog</span>
    - <span class="tok-str">jobs.editorial.blog_manager</span>

<span class="tok-cm"># Optional Reverb broadcasting in .env (Signal-then-Sync)</span>
<span class="tok-cm"># BROADCAST_CONNECTION=reverb</span>
<span class="tok-cm"># UsimServiceProvider handles /broadcasting/auth automatically</span></code></pre>
                        </div>
                    </div>
                    <ul class="wf-tips">
                        @foreach ((array) __('landing.examples.tabs.jobs_realtime.tips') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                {{-- Tab 5: Zero-SQL & Devices v2 --}}
                <div class="wf-example-panel" data-wf-panel="hexagonal_iot" role="tabpanel" hidden>
                    <div class="wf-example-meta">
                        <span class="wf-badge is-accent">{{ t('landing.examples.tabs.hexagonal_iot.badge') }}</span>
                        <h3>{{ t('landing.examples.tabs.hexagonal_iot.title') }}</h3>
                        <p>{{ t('landing.examples.tabs.hexagonal_iot.desc') }}</p>
                    </div>
                    <div class="wf-example-grid">
                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.hexagonal_iot.file_left') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-5a" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-5a"><code><span class="tok-cm"># Run 100% file-backed (Zero-SQL) or mix per domain</span>
<span class="tok-key">USIM_LANGUAGES_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_TRANSLATIONS_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_UNITS_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_PERMISSIONS_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_ROLES_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_USERS_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_DEVICES_REPOSITORY</span>=<span class="tok-str">file</span>
<span class="tok-key">USIM_JOBS_REPOSITORY</span>=<span class="tok-str">memory</span>

<span class="tok-cm"># API-only mode (returns 406 on web catch-all)</span>
<span class="tok-key">USIM_HEADLESS_MODE</span>=<span class="tok-flag">true</span></code></pre>
                        </div>

                        <div class="wf-code-win">
                            <div class="wf-code-head">
                                <span class="wf-code-file">{{ t('landing.examples.tabs.hexagonal_iot.file_right') }}</span>
                                <button type="button" class="wf-copy-btn" data-copy-target="wf-ex-5b" data-copy-label="{{ t('landing.commands.copy') }}" data-copied-label="{{ t('landing.commands.copied') }}">{{ t('landing.commands.copy') }}</button>
                            </div>
                            <pre class="wf-pre" id="wf-ex-5b"><code><span class="tok-cm">// Headless IoT telemetry protected by hashed API key</span>
<span class="tok-cls">Route</span>::<span class="tok-fn">middleware</span>(<span class="tok-str">'usim.device:sensor'</span>)
    -&gt;<span class="tok-fn">post</span>(<span class="tok-str">'/iot/telemetry'</span>, [<span class="tok-cls">TelemetryController</span>::<span class="tok-kw">class</span>, <span class="tok-str">'store'</span>]);

<span class="tok-cm">// Delegated personal device (VR / accessibility / care)</span>
<span class="tok-cls">Route</span>::<span class="tok-fn">middleware</span>(<span class="tok-str">'usim.device:voice.assist'</span>)
    -&gt;<span class="tok-fn">post</span>(<span class="tok-str">'/assist/command'</span>, [<span class="tok-cls">AssistController</span>::<span class="tok-kw">class</span>, <span class="tok-str">'handle'</span>]);

<span class="tok-cm">// Headers supported:</span>
<span class="tok-cm">// X-API-Key | X-USIM-API-Key | Authorization: Bearer &lt;key&gt;</span></code></pre>
                        </div>
                    </div>
                    <ul class="wf-tips">
                        @foreach ((array) __('landing.examples.tabs.hexagonal_iot.tips') as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>

        {{-- ─── Getting Started ─── --}}
        <section id="getting-started" class="wf-section" aria-labelledby="wf-gs-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.getting_started.tag') }}</span>
                <h2 id="wf-gs-title" class="wf-section-title">{{ t('landing.getting_started.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.getting_started.lead') }}</p>
            </div>

            <div class="wf-steps-grid">
                @foreach (['s1', 's2', 's3', 's4'] as $stepKey)
                    @php
                        $stepCmd = t("landing.getting_started.steps.{$stepKey}.cmd");
                    @endphp
                    <article class="wf-step-card">
                        <div class="wf-step-head">
                            <span class="wf-step-num">{{ t("landing.getting_started.steps.{$stepKey}.num") }}</span>
                            <h3>{{ t("landing.getting_started.steps.{$stepKey}.title") }}</h3>
                        </div>
                        <p>{{ t("landing.getting_started.steps.{$stepKey}.desc") }}</p>
                        <div class="wf-step-cmd">
                            <code>{{ $stepCmd }}</code>
                            <button
                                type="button"
                                class="wf-copy-btn"
                                data-copy="{{ $stepCmd }}"
                                data-copy-label="{{ t('landing.commands.copy') }}"
                                data-copied-label="{{ t('landing.commands.copied') }}"
                            >{{ t('landing.commands.copy') }}</button>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="wf-profiles-card">
                <div>
                    <h3>{{ t('landing.getting_started.profiles.title') }}</h3>
                    <p>{{ t('landing.getting_started.profiles.subtitle') }}</p>
                </div>
                <div class="wf-table-wrap">
                    <table class="wf-table">
                        <thead>
                            <tr>
                                <th>{{ t('landing.getting_started.profiles.headers.profile') }}</th>
                                <th>{{ t('landing.getting_started.profiles.headers.units') }}</th>
                                <th>{{ t('landing.getting_started.profiles.headers.modules') }}</th>
                                <th>{{ t('landing.getting_started.profiles.headers.roles') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ((array) __('landing.getting_started.profiles.rows') as $row)
                                <tr>
                                    <td>{{ $row['profile'] }}</td>
                                    <td>{{ $row['units'] }}</td>
                                    <td>{{ $row['modules'] }}</td>
                                    <td>{{ $row['roles'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- ─── Institutes & Logos ─── --}}
        <section id="institutes" class="wf-section" aria-labelledby="wf-inst-title">
            <div class="wf-section-head">
                <span class="wf-section-tag">{{ t('landing.institutes.tag') }}</span>
                <h2 id="wf-inst-title" class="wf-section-title">{{ t('landing.institutes.title') }}</h2>
                <p class="wf-section-lead">{{ t('landing.institutes.lead') }}</p>
            </div>

            <div class="wf-institutes-grid">
                <article class="wf-inst-card">
                    <div class="wf-inst-emblem is-blue">
                        <img src="{{ asset('images/Idei-circular.png') }}" alt="IDEI" loading="lazy">
                    </div>
                    <span class="wf-badge is-accent">{{ t('landing.institutes.items.idei.badge') }}</span>
                    <h3>{{ t('landing.institutes.items.idei.name') }}</h3>
                    <p>{{ t('landing.institutes.items.idei.desc') }}</p>
                </article>

                <article class="wf-inst-card">
                    <div class="wf-inst-emblem is-violet" aria-hidden="true">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="6" x2="10" y1="11" y2="11"/><line x1="8" x2="8" y1="9" y2="13"/><line x1="15" x2="15.01" y1="12" y2="12"/><line x1="18" x2="18.01" y1="10" y2="10"/><path d="M17.32 5H6.68a4 4 0 0 0-3.978 3.59c-.006.052-.01.101-.017.152C2.604 9.416 2 14.456 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.414-1.414A2 2 0 0 1 9.828 16h4.344a2 2 0 0 1 1.414.586L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.545-.604-6.584-.685-7.258-.007-.05-.011-.1-.017-.151A4 4 0 0 0 17.32 5z"/></svg>
                    </div>
                    <span class="wf-badge">{{ t('landing.institutes.items.gamification.badge') }}</span>
                    <h3>{{ t('landing.institutes.items.gamification.name') }}</h3>
                    <p>{{ t('landing.institutes.items.gamification.desc') }}</p>
                </article>

                <article class="wf-inst-card">
                    <div class="wf-inst-emblem" aria-hidden="true">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/></svg>
                    </div>
                    <span class="wf-badge is-accent">{{ t('landing.institutes.items.license.badge') }}</span>
                    <h3>{{ t('landing.institutes.items.license.name') }}</h3>
                    <p>{{ t('landing.institutes.items.license.desc') }}</p>
                </article>
            </div>
        </section>

        {{-- ─── Footer ─── --}}
        <footer class="wf-footer">
            <div>
                <div class="wf-brand">
                    <img class="wf-footer-logo" src="{{ asset('images/Idei-circular.png') }}" alt="IDEI" loading="lazy">
                    <span>USIM Framework</span>
                    <span class="wf-version-pill">{{ t('landing.footer.version_badge') }}</span>
                </div>
                <p class="wf-footer-copy">{{ t('landing.footer.copy') }}</p>
            </div>
            <div class="wf-footer-links">
                <a href="/">{{ t('landing.footer.links.open_app') }}</a>
                @if ($showLocalDesignTools)
                    <a href="/design">{{ t('landing.footer.links.arch_map') }}</a>
                @endif
                <a href="/docs">{{ t('landing.footer.links.docs') }}</a>
                <a href="/terms">{{ t('landing.footer.links.terms') }}</a>
                <a href="https://github.com/idei/usim-framework" target="_blank" rel="noopener">{{ t('landing.footer.links.github') }}</a>
            </div>
        </footer>
    </div>

    <script>
        (() => {
            const root = document.currentScript?.closest('.wf') || document.querySelector('.wf');
            if (!root || root.dataset.wfBound === '1') {
                return;
            }
            root.dataset.wfBound = '1';

            // 1. Generic tabbed groups (Hero preview & Practical examples)
            root.querySelectorAll('[data-wf-tabs]').forEach((group) => {
                const buttons = Array.from(group.querySelectorAll('[data-wf-tab]'));
                const panels = Array.from(group.querySelectorAll('[data-wf-panel]'));

                buttons.forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const target = btn.getAttribute('data-wf-tab');
                        buttons.forEach((b) => {
                            const active = b === btn;
                            b.classList.toggle('is-active', active);
                            b.setAttribute('aria-selected', active ? 'true' : 'false');
                        });
                        panels.forEach((panel) => {
                            panel.hidden = panel.getAttribute('data-wf-panel') !== target;
                        });
                    });
                });
            });

            // 2. Command category filter
            const filterButtons = Array.from(root.querySelectorAll('[data-cmd-filter]'));
            const cmdCards = Array.from(root.querySelectorAll('[data-cmd-cat]'));

            filterButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const filter = btn.getAttribute('data-cmd-filter');
                    filterButtons.forEach((b) => {
                        const active = b === btn;
                        b.classList.toggle('is-active', active);
                        b.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    cmdCards.forEach((card) => {
                        card.hidden = filter !== 'all' && card.getAttribute('data-cmd-cat') !== filter;
                    });
                });
            });

            // 3. Copy-to-clipboard buttons
            const fallbackCopy = (text) => {
                const textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                try {
                    document.execCommand('copy');
                } finally {
                    document.body.removeChild(textarea);
                }
            };

            root.querySelectorAll('.wf-copy-btn').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    let text = btn.getAttribute('data-copy');
                    if (text === null) {
                        const targetId = btn.getAttribute('data-copy-target');
                        const targetEl = targetId ? root.querySelector(`#${targetId}`) : null;
                        text = targetEl ? targetEl.innerText : '';
                    }
                    if (!text) {
                        return;
                    }
                    try {
                        if (navigator.clipboard?.writeText) {
                            await navigator.clipboard.writeText(text);
                        } else {
                            fallbackCopy(text);
                        }
                    } catch {
                        fallbackCopy(text);
                    }
                    const defaultLabel = btn.getAttribute('data-copy-label') || 'Copy';
                    const copiedLabel = btn.getAttribute('data-copied-label') || 'Copied';
                    btn.classList.add('is-copied');
                    btn.textContent = copiedLabel;
                    window.clearTimeout(btn._wfTimer);
                    btn._wfTimer = window.setTimeout(() => {
                        btn.classList.remove('is-copied');
                        btn.textContent = defaultLabel;
                    }, 1600);
                });
            });

            // 4. Smooth scroll for internal anchors within .wf
            root.querySelectorAll('a[href^="#"]').forEach((link) => {
                link.addEventListener('click', (event) => {
                    const id = link.getAttribute('href')?.slice(1);
                    const target = id ? root.querySelector(`#${id}`) : null;
                    if (target) {
                        event.preventDefault();
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                });
            });
        })();
    </script>
</div>
