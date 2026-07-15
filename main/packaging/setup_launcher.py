"""Dependency installer launcher for the portable coco layout."""

from __future__ import annotations

import os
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
    os.environ["coco_core_dir"] = str(core)
    os.environ["coco_setup_mode"] = "1"
    if str(core) not in sys.path:
        sys.path.insert(0, str(core))

    from coco.bootstrap import ensure_dependencies

    ensure_dependencies()


if __name__ == "__main__":
    try:
        main()
    except Exception:
        try:
            with (app_dir() / "setup-error.log").open("a", encoding="utf-8") as f:
                traceback.print_exc(file=f)
        finally:
            raise
