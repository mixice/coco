"""Thin frozen launcher for the portable coco layout."""

from __future__ import annotations

import os
import subprocess
import sys
import traceback
from pathlib import Path


def app_dir() -> Path:
    if getattr(sys, "frozen", False):
        return Path(sys.executable).resolve().parent
    return Path(__file__).resolve().parent.parent


def main() -> None:
    root = app_dir()
    core = Path(os.environ.get("coco_core_dir") or root / "core").resolve()
    os.environ.setdefault("coco_core_dir", str(core))
    if str(core) not in sys.path:
        sys.path.insert(0, str(core))

    from coco.bootstrap import ensure_dependencies, portable_python_exe, runtime_env

    ensure_dependencies()
    pythonw = portable_python_exe(prefer_windowed=True)
    script = core / "coco.pyw"
    subprocess.Popen(
        [str(pythonw), str(script), *sys.argv[1:]],
        cwd=str(root),
        env=runtime_env(),
        stdin=subprocess.DEVNULL,
        close_fds=True,
    )


if __name__ == "__main__":
    try:
        main()
    except Exception:
        try:
            with (app_dir() / "coco-error.log").open("a", encoding="utf-8") as f:
                traceback.print_exc(file=f)
        finally:
            raise
