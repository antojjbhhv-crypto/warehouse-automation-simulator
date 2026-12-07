import pytest

from warehouse_automation.domain.barcode import BARCODE_PREFIX, is_valid_barcode


def test_barcode_prefix_is_shared_constant() -> None:
    assert BARCODE_PREFIX == "SKU-"


@pytest.mark.parametrize(
    "barcode",
    [
        "SKU-1234",
        "SKU-123456",
        "SKU-ABC-123",
        "SKU-A1B2-C3D4",
    ],
)
def test_valid_barcodes(barcode: str) -> None:
    assert is_valid_barcode(barcode)


@pytest.mark.parametrize(
    "barcode",
    [
        "SKU-123",
        "SKU-!!!!",
        "SKU-AB--CD",
        "SKU--ABCD",
        "SKU-1234-",
        "SKU1234",
        "sku-1234",
        " SKU-1234",
        "SKU-АБВГ",
    ],
)
def test_invalid_barcodes(barcode: str) -> None:
    assert not is_valid_barcode(barcode)
