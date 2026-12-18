#!/bin/bash
# dev-setup.sh - Place in SysLog-WebServer root directory

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

echo -e "${GREEN}🚀 Setting up development environment...${NC}"

# Function to check if containers are running
check_containers() {
    if docker-compose ps | grep -q "Up"; then
        echo -e "${YELLOW}⚠️  Containers are running. Stopping them first...${NC}"
        docker-compose down
    fi
}

# Function to start development environment
start_dev() {
    echo -e "${GREEN}📦 Starting development containers...${NC}"
    
    # Ensure debug helper exists
    ./create-debug-helper.sh
    
    # Check if bake can be enabled for better performance
    enable_compose_bake > /dev/null
    
    docker-compose -f docker-compose.yml -f docker-compose.dev.yml up -d
    
    echo -e "${GREEN}📊 Container status:${NC}"
    docker-compose ps
    
    echo -e "${GREEN}🌐 Web frontend available at: http://localhost:8080${NC}"
    echo -e "${GREEN}📝 Watch logs with: docker-compose logs -f web-frontend${NC}"
    echo -e "${GREEN}🔄 Files in ./web-frontend/web/ will auto-reload${NC}"
}

# Function to stop development environment
stop_dev() {
    echo -e "${YELLOW}🛑 Stopping development containers...${NC}"
    docker-compose down
}

# Function to check and enable Docker Compose bake feature
enable_compose_bake() {
    # Check if Docker Compose supports bake feature
    if docker-compose version | grep -q "v2"; then
        echo -e "${GREEN}🚀 Enabling Docker Compose bake for better build performance...${NC}"
        export COMPOSE_BAKE=true
        return 0
    else
        echo -e "${YELLOW}⚠️  Docker Compose bake feature requires Compose v2. Using standard build...${NC}"
        return 1
    fi
}

# Function to rebuild only when needed
rebuild_if_needed() {
    local option=$1
    if [[ "$option" = "--force" ]] || [[ ! -f ".dev-built" ]]; then
        echo -e "${YELLOW}🔨 Rebuilding containers...${NC}"
        
        # Try to use bake if available
        if enable_compose_bake; then
            echo -e "${GREEN}🔄 Using Docker Compose bake for faster builds...${NC}"
            docker-compose -f docker-compose.yml -f docker-compose.dev.yml build --no-cache
        else
            docker-compose -f docker-compose.yml -f docker-compose.dev.yml build --no-cache
        fi
        
        touch .dev-built
    else
        echo -e "${GREEN}✅ Using existing containers (use --force to rebuild)${NC}"
    fi
}

# Function to show logs
show_logs() {
    local service=$1
    if [[ -z "$service" ]]; then
        docker-compose logs -f
    else
        docker-compose logs -f "$service"
    fi
}

# Main script logic
case "$1" in
    "start")
        check_containers
        rebuild_if_needed "$2"
        start_dev
        ;;
    "stop")
        stop_dev
        ;;
    "restart")
        stop_dev
        rebuild_if_needed "$2"
        start_dev
        ;;
    "debug-helper")
        ./create-debug-helper.sh
        ;;
    "logs")
        show_logs "$2"
        ;;
    "rebuild")
        stop_dev
        rebuild_if_needed "--force"
        start_dev
        ;;
    "status")
        docker-compose ps
        ;;
    "bake")
        if [[ "$2" = "off" ]]; then
            echo -e "${YELLOW}🔄 Disabling Docker Compose bake feature...${NC}"
            export COMPOSE_BAKE=false
        else
            enable_compose_bake
            echo -e "${GREEN}ℹ️  COMPOSE_BAKE is now set to: ${COMPOSE_BAKE:-false}${NC}"
        fi
        ;;
    *)
        echo -e "${GREEN}Development Environment Manager${NC}"
        echo ""
        echo "Usage: $0 {start|stop|restart|logs|rebuild|status|bake|debug-helper} [options]"
        echo ""
        echo "Commands:"
        echo "  start [--force]   - Start development environment"
        echo "  stop              - Stop all containers"
        echo "  restart [--force] - Restart environment"
        echo "  logs [service]    - Show logs (all services or specific)"
        echo "  rebuild           - Force rebuild and start"
        echo "  status            - Show container status"
        echo "  bake [off]        - Enable/disable Docker Compose bake feature"
        echo "  debug-helper      - Create or update debug_helper.php file"
        echo ""
        echo "Examples:"
        echo "  $0 start          - Quick start (reuse existing images)"
        echo "  $0 start --force  - Start with rebuild"
        echo "  $0 bake           - Enable Docker Compose bake feature"
        echo "  $0 bake off       - Disable Docker Compose bake feature"
        echo "  $0 logs web-frontend  - Show only web frontend logs"
        ;;
esac