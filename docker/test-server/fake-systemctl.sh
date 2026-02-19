#!/bin/bash
# Fake systemctl shim for Docker containers (no systemd)
# Provides minimal output so the agent's base.sh module works correctly.

case "$1" in
    --failed)
        # Return no failed services (empty output, no header)
        exit 0
        ;;
    is-active)
        # Support --quiet flag (suppress output, just exit code)
        if [[ "$*" == *"--quiet"* ]]; then
            exit 0
        fi
        echo "active"
        exit 0
        ;;
    status)
        echo "● ${2:-unknown}.service - Fake Service"
        echo "     Active: active (running)"
        exit 0
        ;;
    list-units)
        exit 0
        ;;
    *)
        exit 0
        ;;
esac
