#!/bin/bash
# Install the ReachDraft Mac verification bridge as a macOS LaunchAgent.
# Prerequisites: SSH key at ~/.ssh/reachdraft_vps authorized on the VPS.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
AGENT_DIR="$HOME/Library/LaunchAgents"
BIN_DIR="$HOME/.reachdraft/bin"
AGENT="$AGENT_DIR/com.reachdraft.mac-bridge.plist"

mkdir -p "$AGENT_DIR" "$BIN_DIR" "$HOME/.reachdraft"

if [ ! -f "$HOME/.ssh/reachdraft_vps" ]; then
    echo "Creating SSH key $HOME/.ssh/reachdraft_vps ..."
    ssh-keygen -t ed25519 -N "" -f "$HOME/.ssh/reachdraft_vps"
fi

# Copy scripts outside ~/Documents so launchd can run them without TCC prompts.
cp "$SCRIPT_DIR/mac_smtp_socks5.py" "$BIN_DIR/mac_smtp_socks5.py"
cp "$SCRIPT_DIR/mac_verification_bridge.sh" "$BIN_DIR/mac_verification_bridge.sh"
chmod +x "$BIN_DIR/mac_verification_bridge.sh" "$BIN_DIR/mac_smtp_socks5.py"

sed -e "s|__HOME__|$HOME|g" "$SCRIPT_DIR/com.reachdraft.mac-bridge.plist" > "$AGENT"

launchctl unload "$AGENT" 2>/dev/null || true
launchctl load "$AGENT"

echo "Installed and loaded $AGENT"
echo "If the key is not on the VPS yet, run:"
echo "  ssh-copy-id -i $HOME/.ssh/reachdraft_vps.pub root@135.126.197.32"
echo "Check: launchctl list | grep reachdraft"
echo "Logs:  $HOME/.reachdraft/"
