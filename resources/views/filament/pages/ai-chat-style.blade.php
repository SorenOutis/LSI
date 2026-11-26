    <style>
        [x-cloak] {
            display: none !important;
        }

        .welcome-logo,
        .welcome-greeting,
        .welcome-input,
        .welcome-suggestions {
            animation: welcome-enter 0.25s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .welcome-greeting {
            animation-delay: 40ms;
        }

        .welcome-input {
            animation-delay: 80ms;
        }

        .welcome-suggestions {
            animation-delay: 120ms;
        }

        @keyframes welcome-enter {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes welcome-fade {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* ── Quiet Luminance Shimmer ("Thinking 0.8s") ── */
        .echo-thinking-shimmer {
            background: linear-gradient(
                90deg,
                #71717a 0%,
                #71717a 36%,
                #18181b 50%,
                #71717a 64%,
                #71717a 100%
            );
            background-size: 240% 100%;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            animation: echo-shimmer 2.1s linear infinite;
        }

        .dark .echo-thinking-shimmer {
            background: linear-gradient(
                90deg,
                #a1a1aa 0%,
                #a1a1aa 36%,
                #fafafa 50%,
                #a1a1aa 64%,
                #a1a1aa 100%
            );
            background-size: 240% 100%;
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .echo-step-active {
            animation: echo-step-pulse 1.9s ease-in-out infinite;
        }

        .echo-markdown > :first-child {
            margin-top: 0;
        }

        .echo-markdown > :last-child {
            margin-bottom: 0;
        }

        .echo-markdown .echo-md-p {
            margin: 0.65rem 0;
            line-height: 1.7;
        }

        .echo-markdown h2,
        .echo-markdown h3,
        .echo-markdown h4,
        .echo-markdown h5 {
            margin-top: 1.1rem;
            margin-bottom: 0.45rem;
        }

        .echo-markdown ul,
        .echo-markdown .echo-md-ul {
            list-style-type: disc;
            padding-left: 1.35rem;
            margin: 0.55rem 0;
        }

        .echo-markdown ol,
        .echo-markdown .echo-md-ol {
            list-style-type: decimal;
            padding-left: 1.35rem;
            margin: 0.55rem 0;
        }

        .echo-markdown li {
            margin: 0.25rem 0;
            line-height: 1.65;
        }

        .echo-trace-step {
            animation: echo-step-in 0.22s cubic-bezier(0.23, 1, 0.32, 1) backwards;
        }

        /* ── Right-Sidebar Exam Preview Split Pane ── */
        .echo-exam-preview-pane {
            position: fixed;
            inset-block: 0;
            inset-inline-end: 0;
            z-index: 40;
            width: min(100vw, 480px);
            box-shadow: 0 24px 48px -12px rgba(0, 0, 0, 0.28);
        }

        .echo-exam-preview-pane--embed {
            position: fixed;
            inset: 0;
            z-index: 40;
            width: 100%;
            max-width: 100%;
            box-shadow: none;
        }

        .dark .echo-exam-preview-pane {
            color-scheme: dark;
        }

        @media (min-width: 1024px) {
            .echo-chat-main {
                min-width: 380px;
            }

            .echo-exam-preview-pane:not(.echo-exam-preview-pane--embed) {
                position: static;
                inset: auto;
                z-index: auto;
                width: 460px;
                max-width: 44vw;
                box-shadow: none;
            }
        }

        @media (min-width: 1280px) {
            .echo-exam-preview-pane:not(.echo-exam-preview-pane--embed) {
                width: 500px;
                max-width: 42vw;
            }
        }

        @keyframes echo-shimmer {
            0% {
                background-position: 100% 0;
            }
            100% {
                background-position: -100% 0;
            }
        }

        @keyframes echo-step-pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.58;
            }
        }

        @keyframes echo-step-in {
            from {
                opacity: 0;
                transform: translateY(4px);
                filter: blur(2px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
                filter: blur(0);
            }
        }

        /* ── Thinking 3-dots animation ── */
        .thinking-dot {
            display: inline-block;
            width: 4px;
            height: 4px;
            border-radius: 9999px;
            background-color: currentColor;
            animation: thinking-dot-bounce 1.3s infinite ease-in-out both;
        }
        .thinking-dot:nth-child(1) {
            animation-delay: -0.32s;
        }
        .thinking-dot:nth-child(2) {
            animation-delay: -0.16s;
        }
        .thinking-dot:nth-child(3) {
            animation-delay: 0s;
        }

        @keyframes thinking-dot-bounce {
            0%, 80%, 100% {
                transform: scale(0.6);
                opacity: 0.35;
            }
            40% {
                transform: scale(1.25);
                opacity: 1;
            }
        }

        /* ── Geometric Fox (ChatAiOrb from Student Chat) ────────── */
        .wolf-persona {
            --wolf-inner: #ffffff;
        }
        .dark .wolf-persona {
            --wolf-inner: #18181b;
        }

        .wolf-head,
        .wolf-circle,
        .wolf-spark {
            transform-box: view-box;
            transform-origin: 60px 60px;
        }
        .wolf-ear-left {
            transform-origin: 35px 48px;
        }
        .wolf-ear-right {
            transform-origin: 85px 48px;
        }
        .wolf-muzzle {
            transform-origin: 60px 78px;
        }

        .wolf-circle,
        .wolf-spark {
            opacity: 0;
        }

        /* ── Tri-form cycle: Fox -> Circle -> Spark -> Fox (3.6s) ── */
        [data-motion='welcome'] .wolf-head {
            animation: wolf-to-circle 3.6s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='welcome'] .wolf-circle {
            animation: wolf-circle-reveal 3.6s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='welcome'] .wolf-spark {
            animation: wolf-spark-reveal 3.6s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='welcome'] .wolf-ear-left {
            animation: wolf-ear-fold-left 3.6s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='welcome'] .wolf-ear-right {
            animation: wolf-ear-fold-right 3.6s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='welcome'] .wolf-muzzle {
            animation: wolf-muzzle-retract 3.6s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }

        [data-motion='listening'] .wolf-ear-left {
            animation: wolf-listen-left 2.5s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='listening'] .wolf-ear-right {
            animation: wolf-listen-right 2.5s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='thinking'] .wolf-head {
            animation: wolf-think 2s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }
        [data-motion='speaking'] .wolf-muzzle {
            animation: wolf-speak 0.5s cubic-bezier(0.77, 0, 0.175, 1) infinite !important;
        }

        @keyframes wolf-to-circle {
            0%, 14%, 86%, 100% {
                transform: scale(1) rotate(0deg);
                opacity: 1;
            }
            26%, 74% {
                transform: scale(0.2) rotate(30deg);
                opacity: 0;
            }
        }

        @keyframes wolf-circle-reveal {
            0%, 14%, 54%, 100% {
                transform: scale(0);
                opacity: 0;
            }
            26%, 42% {
                transform: scale(1);
                opacity: 1;
            }
        }

        @keyframes wolf-spark-reveal {
            0%, 42%, 86%, 100% {
                transform: scale(0) rotate(-35deg);
                opacity: 0;
            }
            54%, 72% {
                transform: scale(1) rotate(0deg);
                opacity: 1;
            }
        }

        @keyframes wolf-ear-fold-left {
            0%, 14%, 86%, 100% {
                transform: rotate(0deg);
            }
            26%, 74% {
                transform: rotate(25deg) translate(6px, 8px);
            }
        }

        @keyframes wolf-ear-fold-right {
            0%, 14%, 86%, 100% {
                transform: rotate(0deg);
            }
            26%, 74% {
                transform: rotate(-25deg) translate(-6px, 8px);
            }
        }

        @keyframes wolf-muzzle-retract {
            0%, 14%, 86%, 100% {
                transform: translateY(0) scale(1);
            }
            26%, 74% {
                transform: translateY(-8px) scale(0.7);
            }
        }

        @keyframes wolf-listen-left {
            0%, 80%, 100% { transform: rotate(0deg); }
            40% { transform: rotate(-7deg); }
        }
        @keyframes wolf-listen-right {
            0%, 80%, 100% { transform: rotate(0deg); }
            40% { transform: rotate(7deg); }
        }
        @keyframes wolf-think {
            0%, 100% { transform: rotate(-3deg); opacity: 1; }
            50% { transform: rotate(3deg); opacity: 0.7; }
        }
        @keyframes wolf-speak {
            0%, 100% { transform: scaleY(1); }
            50% { transform: scaleY(0.92); }
        }

        @media (prefers-reduced-motion: reduce) {
            .welcome-logo,
            .welcome-greeting,
            .welcome-input,
            .welcome-suggestions {
                animation: welcome-fade 0.2s ease-out both;
            }
            .echo-thinking-shimmer {
                background: none;
                -webkit-background-clip: border-box;
                background-clip: border-box;
                color: #71717a;
                animation: none;
            }
            .dark .echo-thinking-shimmer {
                color: #a1a1aa;
            }
            .echo-step-active,
            .echo-trace-step {
                animation: none;
                filter: none;
            }
            .fox-float,
            .wolf-head,
            .wolf-circle,
            .wolf-spark,
            .wolf-ear-left,
            .wolf-ear-right,
            .wolf-muzzle {
                animation: none !important;
            }
            *,
            *::before,
            *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>