#!/bin/bash
# OpsJur Agent — Shared sanitization library
# Strips secrets from values before they are sent to the central server.

sanitize() {
    local input="$1"

    # Password patterns: password=xxx, passwd=xxx, pwd=xxx
    input=$(echo "$input" | sed -E 's/(password|passwd|pwd|secret|token)=\S+/\1=***REDACTED***/gi')

    # JWT tokens: eyJ...
    input=$(echo "$input" | sed -E 's/eyJ[A-Za-z0-9_-]+\.eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+/***REDACTED***/g')

    # AWS access keys: AKIA...
    input=$(echo "$input" | sed -E 's/AKIA[0-9A-Z]{16}/***REDACTED***/g')

    # AWS secret keys (40 chars base64-like after a separator)
    input=$(echo "$input" | sed -E 's/[A-Za-z0-9/+=]{40}/***REDACTED***/g')

    # Generic API keys: sk-..., sk_live_..., sk_test_...
    input=$(echo "$input" | sed -E 's/sk[-_][A-Za-z0-9_-]{20,}/***REDACTED***/g')

    # GitHub tokens: ghp_, gho_, ghs_, ghr_
    input=$(echo "$input" | sed -E 's/gh[posr]_[A-Za-z0-9_]{36,}/***REDACTED***/g')

    # Authorization headers
    input=$(echo "$input" | sed -E 's/(Authorization:\s*)(Bearer|Basic|Token)\s+\S+/\1\2 ***REDACTED***/gi')

    # Database connection strings: mysql://user:pass@host, postgres://...
    input=$(echo "$input" | sed -E 's/(mysql|postgres|postgresql|redis|mongodb):\/\/[^@]+@/\1:\/\/***REDACTED***@/g')

    # Custom patterns from agent.conf
    if [ -n "${REDACT_PATTERNS:-}" ]; then
        local IFS='|'
        for pattern in $REDACT_PATTERNS; do
            input=$(echo "$input" | sed -E "s/${pattern}[=:][^ \t]+/${pattern}=***REDACTED***/g")
        done
    fi

    echo "$input"
}

# Sanitize an entire file, outputting to stdout
sanitize_file() {
    local file="$1"
    if [ ! -f "$file" ]; then
        echo ""
        return
    fi
    while IFS= read -r line; do
        sanitize "$line"
    done < "$file"
}
