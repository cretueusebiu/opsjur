#!/bin/bash
# OpsJur — Test Agent Helper
# Automates: create test server → bootstrap agent → run first report
#
# Prerequisites: Laravel app running via Valet at https://opsjur.test
#
# Usage:
#   ./scripts/test-agent.sh              # Full setup (create server + bootstrap + run)
#   ./scripts/test-agent.sh bootstrap    # Bootstrap only (pass API_KEY env var)
#   ./scripts/test-agent.sh run          # Trigger a manual agent run
#   ./scripts/test-agent.sh logs         # Tail the agent log
#   ./scripts/test-agent.sh shell        # Open a shell on the test server
set -euo pipefail

COMPOSE="docker compose -f docker-compose.test-server.yml"
APP_URL="${APP_URL:-https://opsjur.test}"

# Colors
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

info()  { echo -e "${GREEN}==>${NC} $1"; }
warn()  { echo -e "${YELLOW}==>${NC} $1"; }
error() { echo -e "${RED}==>${NC} $1"; }

case "${1:-setup}" in
    setup)
        info "Step 1: Starting test-server container..."
        $COMPOSE up -d --build

        info "Step 2: Creating test server and getting API key..."
        API_KEY=$(php artisan opsjur:create-test-server 2>&1 | grep "API Key:" | awk '{print $NF}')

        if [ -z "$API_KEY" ]; then
            error "Failed to create test server. Make sure the database is seeded."
            error "Try: php artisan migrate:fresh --seed"
            exit 1
        fi

        info "API Key: ${API_KEY}"

        info "Step 3: Bootstrapping agent on test-server..."
        $COMPOSE exec -T test-server bash -c \
            "curl -ksf -H 'Authorization: Bearer ${API_KEY}' ${APP_URL}/api/agent/bootstrap | API_KEY=${API_KEY} CURL_INSECURE=1 bash"

        info "Step 4: Running first agent report..."
        $COMPOSE exec -T test-server bash /opt/opsjur/agent.sh

        echo ""
        info "Done! Check the dashboard at ${APP_URL}/dashboard"
        info "To run another report:  ./scripts/test-agent.sh run"
        info "To view agent logs:     ./scripts/test-agent.sh logs"
        ;;

    bootstrap)
        if [ -z "${API_KEY:-}" ]; then
            error "API_KEY environment variable required."
            echo "Usage: API_KEY=your-key ./scripts/test-agent.sh bootstrap"
            exit 1
        fi

        info "Bootstrapping agent with provided API key..."
        $COMPOSE exec -T test-server bash -c \
            "curl -ksf -H 'Authorization: Bearer ${API_KEY}' ${APP_URL}/api/agent/bootstrap | API_KEY=${API_KEY} CURL_INSECURE=1 bash"
        info "Bootstrap complete."
        ;;

    run)
        info "Triggering manual agent report..."
        $COMPOSE exec -T test-server bash /opt/opsjur/agent.sh
        info "Report sent."
        ;;

    logs)
        info "Tailing agent log (Ctrl+C to stop)..."
        $COMPOSE exec test-server tail -f /var/log/opsjur-agent.log 2>/dev/null || warn "No log file yet. Run the agent first."
        ;;

    shell)
        info "Opening shell on test-server..."
        $COMPOSE exec test-server bash
        ;;

    stop)
        info "Stopping test-server..."
        $COMPOSE down
        ;;

    *)
        echo "Usage: $0 {setup|bootstrap|run|logs|shell|stop}"
        exit 1
        ;;
esac
