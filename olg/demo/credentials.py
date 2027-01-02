"""Private credentials for generated, local synthetic Moodle accounts only."""
from __future__ import annotations

import ctypes
import hashlib
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

FILENAME = "private-demo-accounts.bin"


def _binding(plan):
    fields = {k: plan[k] for k in ("base_url", "course_id", "accounts")}
    return hashlib.sha256(json.dumps(fields, sort_keys=True, ensure_ascii=False).encode("utf-8")).hexdigest()


def _generated_demo(plan):
    return (plan.get("platform") == "moodle"
            and plan.get("synthetic") is True
            and urlsplit(plan["base_url"]).hostname in ("localhost", "127.0.0.1", "::1")
            and set(plan.get("accounts", {})) == {"student", "teacher"}
            and all(name.startswith("olg-demo-") for name in plan["accounts"].values()))


def _dpapi(data, protect):
    """Use Windows CurrentUser DPAPI, never a machine-wide credential."""
    from ctypes import wintypes

    class Blob(ctypes.Structure):
        _fields_ = [("cbData", wintypes.DWORD),
                    ("pbData", ctypes.POINTER(ctypes.c_ubyte))]

    raw = (ctypes.c_ubyte * len(data)).from_buffer_copy(data)
    source = Blob(len(data), ctypes.cast(raw, ctypes.POINTER(ctypes.c_ubyte)))
    target = Blob()
    crypt = ctypes.WinDLL("crypt32", use_last_error=True)
    kernel = ctypes.WinDLL("kernel32", use_last_error=True)
    kernel.LocalFree.argtypes = [ctypes.c_void_p]
    kernel.LocalFree.restype = ctypes.c_void_p
    func = crypt.CryptProtectData if protect else crypt.CryptUnprotectData
    func.restype = wintypes.BOOL
    func.argtypes = [ctypes.POINTER(Blob), ctypes.c_void_p, ctypes.c_void_p,
                     ctypes.c_void_p, ctypes.c_void_p, wintypes.DWORD, ctypes.POINTER(Blob)]
    if not func(ctypes.byref(source), None, None, None, None, 1, ctypes.byref(target)):
        raise OSError("Windows could not protect or recover the synthetic credential.")
    try:
        return ctypes.string_at(target.pbData, target.cbData)
    finally:
        kernel.LocalFree(ctypes.cast(target.pbData, ctypes.c_void_p))


def save_generated(parent, plan, password):
    if not _generated_demo(plan) or not isinstance(password, str) or len(password) < 12:
        raise ValueError("Refusing to store credentials for a non-generated or nonlocal demo.")
    payload = json.dumps({"binding": _binding(plan), "password": password}, ensure_ascii=False).encode("utf-8")
    if os.name == "nt":
        payload = b"OLG-DPAPI\n" + _dpapi(payload, True)
    else:
        payload = b"OLG-PRIVATE\n" + payload
    path = Path(parent) / FILENAME
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    with os.fdopen(fd, "wb") as stream:
        stream.write(payload)
    return path


def load_generated(parent, plan):
    path = Path(parent) / FILENAME
    if not _generated_demo(plan) or not path.is_file() or path.is_symlink():
        return None
    if os.name != "nt" and path.stat().st_mode & 0o077:
        raise ValueError("The synthetic credential file is not private; reset permissions or create a fresh demo.")
    header, sep, payload = path.read_bytes().partition(b"\n")
    if not sep or len(payload) > 65536:
        raise ValueError("Invalid local synthetic credential file.")
    if header == b"OLG-DPAPI" and os.name == "nt":
        payload = _dpapi(payload, False)
    elif header != b"OLG-PRIVATE" or os.name == "nt":
        raise ValueError("The saved demo credential is not readable on this computer.")
    info = json.loads(payload)
    if info.get("binding") != _binding(plan):
        raise ValueError("The private demo credential does not match this local course/account manifest.")
    password = info.get("password")
    if not isinstance(password, str) or len(password) < 12:
        raise ValueError("Invalid synthetic credential.")
    return password
