#!/usr/bin/env python3
"""Minimal SOCKS5 (RFC 1928) proxy for ReachDraft SMTP verification on macOS.

Reacher supports a SOCKS5 proxy for its SMTP checks. Running this on a Mac with
outbound TCP port 25 open lets the VPS Reacher backend perform real mailbox
checks while the Laravel app, database and queue stay on the VPS.

Only CONNECT to the allowed ports (default: 25) is accepted, so this proxy
cannot be abused as a general-purpose tunnel.
"""

import argparse
import select
import socket
import struct
import sys
import threading
import time

VER = 5
CMD_CONNECT = 1
ATYP_IPV4 = 1
ATYP_DOMAIN = 3
ATYP_IPV6 = 4


def log(msg):
    print(f"[{time.strftime('%Y-%m-%d %H:%M:%S')}] {msg}", flush=True)


def recv_exact(sock, n):
    data = bytearray()
    while len(data) < n:
        chunk = sock.recv(n - len(data))
        if not chunk:
            raise EOFError("connection closed")
        data.extend(chunk)
    return bytes(data)


def socks_reply(rep, atyp=ATYP_IPV4, addr=b"\x00\x00\x00\x00", port=0):
    return struct.pack("!BBBB", VER, rep, 0, atyp) + addr + struct.pack("!H", port)


def resolve_target(sock):
    header = recv_exact(sock, 4)
    ver, cmd, rsv, atyp = header
    if ver != VER or cmd != CMD_CONNECT:
        raise ValueError(f"unsupported SOCKS request: ver={ver} cmd={cmd}")

    if atyp == ATYP_IPV4:
        host = socket.inet_ntoa(recv_exact(sock, 4))
    elif atyp == ATYP_DOMAIN:
        length = recv_exact(sock, 1)[0]
        host = recv_exact(sock, length).decode("ascii")
    elif atyp == ATYP_IPV6:
        host = socket.inet_ntop(socket.AF_INET6, recv_exact(sock, 16))
    else:
        raise ValueError(f"unsupported ATYP {atyp}")

    port = struct.unpack("!H", recv_exact(sock, 2))[0]
    return host, port


def pipe(src, dst):
    try:
        while True:
            r, _, _ = select.select([src], [], [], 60)
            if not r:
                return
            data = src.recv(65536)
            if not data:
                return
            dst.sendall(data)
    except (OSError, ValueError):
        return


def handle_client(client, allowed_ports, timeout):
    client.settimeout(timeout)
    remote = None
    try:
        greeting = recv_exact(client, 2)
        ver, nmethods = greeting
        if ver != VER:
            raise ValueError("not SOCKS5")
        methods = recv_exact(client, nmethods)
        if 0 not in methods:
            client.sendall(socks_reply(0xFF))
            return
        # No-auth method only; Reacher sends [5, 1, 0] when no proxy credentials are set.
        client.sendall(struct.pack("!BB", VER, 0))

        host, port = resolve_target(client)
        if port not in allowed_ports:
            log(f"DENY {host}:{port} (port not allowed)")
            client.sendall(socks_reply(0x02))
            return

        remote = socket.create_connection((host, port), timeout=timeout)
        remote.settimeout(None)
        client.settimeout(None)
        client.sendall(socks_reply(0x00))
        log(f"CONNECT {host}:{port} OK")

        t1 = threading.Thread(target=pipe, args=(client, remote), daemon=True)
        t2 = threading.Thread(target=pipe, args=(remote, client), daemon=True)
        t1.start()
        t2.start()
        t1.join()
        t2.join()
    except (EOFError, OSError, ValueError) as exc:
        try:
            code = 0x05 if isinstance(exc, (OSError, EOFError)) else 0x07
            client.sendall(socks_reply(code))
        except OSError:
            pass
        log(f"ERROR {exc}")
    finally:
        if remote is not None:
            try:
                remote.close()
            except OSError:
                pass
        try:
            client.close()
        except OSError:
            pass


def main():
    parser = argparse.ArgumentParser(description="ReachDraft MAC SOCKS5 SMTP proxy")
    parser.add_argument("--host", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=1080)
    parser.add_argument("--ports", default="25", help="Comma-separated allowed TCP ports")
    parser.add_argument("--timeout", type=int, default=20)
    args = parser.parse_args()

    allowed_ports = {int(p.strip()) for p in args.ports.split(",") if p.strip()}
    server = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    server.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    server.bind((args.host, args.port))
    server.listen(64)
    log(f"ReachDraft SOCKS5 proxy listening on {args.host}:{args.port} (ports: {sorted(allowed_ports)})")

    try:
        while True:
            client, addr = server.accept()
            threading.Thread(
                target=handle_client,
                args=(client, allowed_ports, args.timeout),
                daemon=True,
            ).start()
    except KeyboardInterrupt:
        log("stopping")
    finally:
        server.close()


if __name__ == "__main__":
    main()
