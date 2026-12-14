import socketserver
from pathlib import Path
from datetime import datetime
import re
import uuid
import os

os.umask(0o077)

OUTPUT = Path(__file__).parent / "receipts"
OUTPUT.mkdir(exist_ok=True)

class PrinterHandler(socketserver.BaseRequestHandler):
    def handle(self):
        data = bytearray()
        self.request.settimeout(10)

        try:
            while True:
                chunk = self.request.recv(4096)
                if not chunk:
                    break
                data.extend(chunk)

                if len(data) > 256 * 1024:
                    print("Receipt size limit exceeded.", flush=True)
                    return
        except TimeoutError:
            print("Zeitlimit erreicht.", flush=True)

        if not data:
            return

        stamp = datetime.now().strftime("%Y%m%d-%H%M%S-%f")
        name = f"bon-{stamp}-{uuid.uuid4().hex[:8]}"

        raw = bytes(data)
        (OUTPUT / f"{name}.bin").write_bytes(raw)

        clean = raw.replace(b"\x1b@", b"")
        clean = re.sub(rb"\x1b[aE][\x00-\x02]", b"", clean)
        clean = re.sub(rb"\x1d[!B][\x00-\xff]", b"", clean)

        clean = clean.replace(b"\x1bt\x13", b"")
        clean = clean.replace(b"\x1dV\x00", b"")
        clean = re.sub(rb"[\x00-\x08\x0b-\x1f\x7f]", b"", clean)

        text = clean.decode("cp858", errors="replace")
        (OUTPUT / f"{name}.txt").write_text(
            text, encoding="utf-8"
        )

        print("\n" + "=" * 48)
        print(f"DRUCKAUFTRAG: {name}")
        print(f"Empfangen: {len(raw)} Bytes")
        print(f"Papierabschnitt: {b'\x1dV\x00' in raw}")
        print("=" * 48)
        print(text)
        print("=" * 48, flush=True)

class PrinterServer(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True

if __name__ == "__main__":
    host = os.environ.get("PRINTER_BIND", "127.0.0.1")
    port = int(os.environ.get("PRINTER_PORT", "9100"))

    if not 1 <= port <= 65535:
        raise ValueError("Invalid printer port")

    with PrinterServer((host, port), PrinterHandler) as server:
        print(f"Virtueller Drucker: {host}:{port}", flush=True)
        print(f"Ausgabeordner: {OUTPUT}", flush=True)
        print("Warte auf Druckauftraege ...", flush=True)
        server.serve_forever()
