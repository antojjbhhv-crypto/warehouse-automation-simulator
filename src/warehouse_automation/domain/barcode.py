"""Shared barcode format used by the API and the simulator."""

from __future__ import annotations

import re

BARCODE_PREFIX = "SKU-"
MIN_SUFFIX_LENGTH = 4

_BARCODE_SUFFIX_PATTERN = re.compile(
    rf"(?=[A-Z0-9-]{{{MIN_SUFFIX_LENGTH},}}$)[A-Z0-9]+(?:-[A-Z0-9]+)*$"
)


def is_valid_barcode(barcode: str) -> bool:
    """Return whether a barcode matches the warehouse scanning format."""
    if not barcode.startswith(BARCODE_PREFIX):
        return False

    suffix = barcode[len(BARCODE_PREFIX) :]
    return _BARCODE_SUFFIX_PATTERN.fullmatch(suffix) is not None
