"""Pydantic request and response models for the HTTP API."""

from __future__ import annotations

from datetime import datetime
from typing import Any

from pydantic import BaseModel, ConfigDict, Field, field_validator
from pydantic_core import PydanticCustomError

from warehouse_automation.domain.barcode import is_valid_barcode
from warehouse_automation.domain.enums import ConveyorState, EventType, ItemState


class HealthResponse(BaseModel):
    """Service health information."""

    status: str
    service: str
    version: str


class ConfigResponse(BaseModel):
    """Configuration visible to API clients."""

    valid_zones: list[str]
    max_queue_size: int
    barcode_prefix: str


class StatusResponse(BaseModel):
    """Current conveyor and queue state."""

    conveyor_state: ConveyorState
    tick: int
    queue_size: int
    pending_item_ids: list[str]
    processed_items: int


class ItemCreate(BaseModel):
    """Payload for adding one warehouse item."""

    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True)

    item_id: str = Field(min_length=1, max_length=64, examples=["ITEM-001"])
    barcode: str = Field(min_length=1, max_length=128, examples=["SKU-123456"])
    destination_zone: str = Field(min_length=1, max_length=32, examples=["A"])

    @field_validator("barcode")
    @classmethod
    def validate_barcode(cls, value: str) -> str:
        if not is_valid_barcode(value):
            raise PydanticCustomError(
                "invalid_barcode",
                "Barcode format is invalid",
            )
        return value


class ItemResponse(BaseModel):
    """Serialized warehouse item."""

    model_config = ConfigDict(from_attributes=True)

    item_id: str
    barcode: str
    requested_zone: str
    status: ItemState
    assigned_zone: str | None
    queue_sequence: int | None = None
    created_at: datetime | None = None


class ItemPage(BaseModel):
    """One page of warehouse items."""

    items: list[ItemResponse]
    total: int
    limit: int
    offset: int


class SortingOperationResponse(BaseModel):
    """One persisted sorting operation with the item barcode."""

    model_config = ConfigDict(from_attributes=True)

    id: int
    item_id: str
    barcode: str
    requested_zone: str
    assigned_zone: str
    result: ItemState
    processed_at: datetime


class SortingOperationPage(BaseModel):
    """One page of sorting operations."""

    operations: list[SortingOperationResponse]
    total: int
    limit: int
    offset: int


class EventResponse(BaseModel):
    """One event from the simulation journal."""

    model_config = ConfigDict(from_attributes=True)

    sequence: int
    tick: int
    event_type: EventType
    message: str
    item_id: str | None
    details: dict[str, Any]


class StepResponse(BaseModel):
    """Result of one processing step."""

    processed_item: ItemResponse
    status: StatusResponse


class EmergencyStopRequest(BaseModel):
    """Optional reason supplied with an emergency stop request."""

    model_config = ConfigDict(extra="forbid", str_strip_whitespace=True)

    reason: str = Field(
        default="Emergency stop activated",
        min_length=1,
        max_length=200,
    )


class ErrorResponse(BaseModel):
    """Standard error envelope returned by the API."""

    detail: str
    code: str | None = None
    field: str | None = None
