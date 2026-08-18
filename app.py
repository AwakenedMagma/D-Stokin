#!/usr/bin/env python3
"""
Launcher D-Stokin.
Jalankan dari folder inventaris dengan perintah:
    py app.py
atau:
    python app.py

Fungsi:
1. Menjalankan layanan estimasi stok lokal di http://127.0.0.1:5055
2. Menjalankan PHP built-in server dari folder public di http://127.0.0.1:8888/login.php
"""
from __future__ import annotations

import json
import math
import os
import shutil
import signal
import subprocess
import sys
import threading
import time
import webbrowser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Iterable, List, Tuple

PROJECT_DIR = Path(__file__).resolve().parent
PUBLIC_DIR = PROJECT_DIR / "public"
WEB_HOST = os.environ.get("WEB_HOST", "127.0.0.1")
WEB_PORT = int(os.environ.get("WEB_PORT", "8888"))
AI_HOST = os.environ.get("AI_HOST", "127.0.0.1")
AI_PORT = int(os.environ.get("AI_PORT", "5055"))


def _clean_series(values: Iterable[object]) -> List[float]:
    series: List[float] = []
    for value in values:
        try:
            x = float(value)
        except (TypeError, ValueError):
            continue
        if math.isfinite(x):
            series.append(max(0.0, x))
    return series


def _moving_average_forecast(series: List[float], periods: int) -> Tuple[List[float], str]:
    """Fallback jika statsmodels belum diinstal atau data terlalu pendek."""
    if not series:
        return [0.0] * periods, "fallback_empty"
    if len(series) == 1:
        return [max(0.0, series[0])] * periods, "fallback_single_point"

    window = min(7, len(series))
    recent = series[-window:]
    base = sum(recent) / window

    # Tambahkan drift ringan dari 2 titik terakhir agar lebih responsif.
    drift = 0.0
    if len(series) >= 2:
        drift = (series[-1] - series[-2]) * 0.20

    forecast = []
    current = base
    for _ in range(periods):
        current = max(0.0, current + drift)
        forecast.append(round(current, 4))
        drift *= 0.72
    return forecast, "fallback_moving_average"


def arima_forecast(series: List[float], periods: int = 7, order: Tuple[int, int, int] = (1, 1, 1)) -> Tuple[List[float], str]:
    periods = max(1, min(int(periods), 365))
    series = _clean_series(series)

    if len(series) < 8 or sum(series) == 0:
        return _moving_average_forecast(series, periods)

    try:
        # Import di dalam fungsi agar app.py tetap bisa berjalan meski requirements belum dipasang.
        import warnings
        import numpy as np
        from statsmodels.tsa.arima.model import ARIMA

        y = np.asarray(series, dtype=float)
        with warnings.catch_warnings():
            warnings.simplefilter("ignore")
            model = ARIMA(y, order=order, enforce_stationarity=False, enforce_invertibility=False)
            result = model.fit()
            pred = result.forecast(steps=periods)

        forecast = [round(max(0.0, float(x)), 4) for x in pred]
        if len(forecast) != periods or any(not math.isfinite(x) for x in forecast):
            return _moving_average_forecast(series, periods)
        return forecast, "statsmodels_arima"
    except Exception:
        return _moving_average_forecast(series, periods)


class ForecastHandler(BaseHTTPRequestHandler):
    server_version = "DStokinAI/1.0"

    def _send_json(self, status: int, payload: dict) -> None:
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self) -> None:  # noqa: N802
        if self.path.rstrip("/") == "/api/health":
            self._send_json(200, {"ok": True, "service": "D-Stokin AI Forecast", "port": AI_PORT})
        else:
            self._send_json(404, {"ok": False, "error": "Endpoint tidak ditemukan."})

    def do_POST(self) -> None:  # noqa: N802
        if self.path.rstrip("/") != "/api/arima/forecast":
            self._send_json(404, {"ok": False, "error": "Endpoint tidak ditemukan."})
            return

        try:
            length = int(self.headers.get("Content-Length", "0"))
            raw = self.rfile.read(length).decode("utf-8") if length else "{}"
            data = json.loads(raw)
            series = _clean_series(data.get("series", []))
            periods = int(data.get("periods", 7))
            order_raw = data.get("order", [1, 1, 1])
            order = tuple(int(x) for x in order_raw[:3]) if isinstance(order_raw, list) else (1, 1, 1)
            if len(order) != 3:
                order = (1, 1, 1)

            forecast, method = arima_forecast(series, periods, order)  # type: ignore[arg-type]
            self._send_json(200, {
                "ok": True,
                "method": method,
                "order": list(order),
                "input_points": len(series),
                "forecast": forecast,
            })
        except Exception as exc:
            self._send_json(400, {"ok": False, "error": str(exc)})

    def log_message(self, format: str, *args: object) -> None:
        # Kurangi noise terminal. Aktifkan debug manual jika perlu.
        if os.environ.get("AI_DEBUG") == "1":
            super().log_message(format, *args)


def start_ai_server() -> ThreadingHTTPServer:
    server = ThreadingHTTPServer((AI_HOST, AI_PORT), ForecastHandler)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    return server


def start_php_server() -> subprocess.Popen:
    php_bin = shutil.which("php")
    if not php_bin:
        print("\n[ERROR] PHP CLI tidak ditemukan.")
        print("Install/aktifkan PHP terlebih dahulu, atau jalankan via XAMPP/MAMP seperti biasa.")
        print("Pastikan perintah 'php -v' bisa dijalankan dari terminal/CMD.")
        sys.exit(1)

    cmd = [php_bin, "-S", f"{WEB_HOST}:{WEB_PORT}", "-t", str(PUBLIC_DIR)]
    return subprocess.Popen(cmd, cwd=str(PROJECT_DIR))


def main() -> int:
    print("============================================================")
    print(" D-Stokin - Web Inventaris dan Prediksi Stok")
    print("============================================================")

    ai_server = start_ai_server()
    print(f"[OK] AI Forecast API aktif: http://{AI_HOST}:{AI_PORT}/api/health")

    php_process = start_php_server()
    url = f"http://{WEB_HOST}:{WEB_PORT}/login.php"
    print(f"[OK] Web server aktif: {url}")
    print("[INFO] Tekan CTRL+C untuk menghentikan server.\n")

    time.sleep(1.0)
    if os.environ.get("NO_BROWSER") != "1":
        webbrowser.open(url)

    shutting_down = {"value": False}

    def shutdown(_signum=None, _frame=None) -> None:
        if shutting_down["value"]:
            return
        shutting_down["value"] = True
        print("\n[INFO] Menghentikan server...")
        ai_server.shutdown()
        if php_process.poll() is None:
            php_process.terminate()
            try:
                php_process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                php_process.kill()
        sys.exit(0)

    signal.signal(signal.SIGINT, shutdown)
    if hasattr(signal, "SIGTERM"):
        signal.signal(signal.SIGTERM, shutdown)

    try:
        return php_process.wait()
    finally:
        shutdown()


if __name__ == "__main__":
    raise SystemExit(main())
