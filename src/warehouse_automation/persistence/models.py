"""SQLAlchemy models for the PostgreSQL persistence layer.

These records are deliberately separate from the simulator domain objects.
The domain engine must remain usable without a database connection.
"""

from __future__ import annotations

from collections.abc import Iterable
from datetime import datetime
from typing import Any

from sqlalchemy import (
    BigInteger,
    CheckConstraint,
    DateTime,
    ForeignKey,
    Index,
    Integer,
    Sequence,
    String,
    Text,
    func,
    text,
)
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, mapped_column, relationship

from warehouse_automation.domain.enums import ConveyorState, ItemState
from warehouse_automation.persistence.database import Base

CONVEYOR_STATE_VALUES = tuple(state.value for state in ConveyorState)
ITEM_STATE_VALUES = tuple(state.value for state in ItemState)
SORTING_RESULT_VALUES = (ItemState.SORTED.value, ItemState.REJECTED.value)


def _sql_in_list(values: Iterable[str]) -> str:
    return ", ".join(f"'{value}'" for value in values)


queue_sequence_generator = Sequence(
    "warehouse_queue_sequence",
    metadata=Base.metadata,
    start=1,
)


class WarehouseItemRecord(Base):
    """Current state of one item in the warehouse."""

    __tablename__ = "warehouse_items"
    __table_args__ = (
        CheckConstraint(
            f"status IN ({_sql_in_list(ITEM_STATE_VALUES)})",
            name="ck_warehouse_items_status",
        ),
        Index("ix_warehouse_items_status", "status"),
        Index("ix_warehouse_items_created_at", "created_at"),
    )

    item_id: Mapped[str] = mapped_column(String(64), primary_key=True)
    barcode: Mapped[str] = mapped_column(String(128), nullable=False)
    requested_zone: Mapped[str] = mapped_column(String(32), nullable=False)
    assigned_zone: Mapped[str | None] = mapped_column(String(32), nullable=True)
    status: Mapped[str] = mapped_column(
        String(20),
        nullable=False,
        default="waiting",
        server_default="waiting",
    )
    queue_sequence: Mapped[int] = mapped_column(
        BigInteger,
        queue_sequence_generator,
        server_default=queue_sequence_generator.next_value(),
        nullable=False,
        unique=True,
        index=True,
    )
    created_at: Mapped[datetime] = mapped_column(
        DateTime(timezone=True),
        nullable=False,
        server_default=func.now(),
    )

    operations: Mapped[list[SortingOperation]] = relationship(back_populates="item")


class SortingOperation(Base):
    """Append-only history of one sorting decision.

    ``result`` is taken from the domain ``ItemState`` enum. The table has no
    update or append triggers; immutability is an application-level convention.
    """

    __tablename__ = "sorting_operations"
    __table_args__ = (
        CheckConstraint(
            f"result IN ({_sql_in_list(SORTING_RESULT_VALUES)})",
            name="ck_sorting_operations_result",
        ),
        Index("ix_sorting_operations_item_id", "item_id"),
        Index("ix_sorting_operations_processed_at", "processed_at"),
    )

    id: Mapped[int] = mapped_column(BigInteger, primary_key=True, autoincrement=True)
    item_id: Mapped[str] = mapped_column(
        ForeignKey("warehouse_items.item_id", ondelete="RESTRICT"),
        nullable=False,
    )
    requested_zone: Mapped[str] = mapped_column(String(32), nullable=False)
    assigned_zone: Mapped[str] = mapped_column(String(32), nullable=False)
    result: Mapped[str] = mapped_column(String(20), nullable=False)
    processed_at: Mapped[datetime] = mapped_column(
        DateTime(timezone=True),
        nullable=False,
        server_default=func.now(),
    )

    item: Mapped[WarehouseItemRecord] = relationship(back_populates="operations")


class ConveyorEvent(Base):
    """Append-only journal of conveyor and equipment events."""

    __tablename__ = "conveyor_events"
    __table_args__ = (
        CheckConstraint(
            "severity IN ('INFO', 'WARNING', 'ERROR')",
            name="ck_conveyor_events_severity",
        ),
        CheckConstraint(
            "sequence > 0",
            name="ck_conveyor_events_sequence_positive",
        ),
        CheckConstraint(
            "tick >= 0",
            name="ck_conveyor_events_tick_nonnegative",
        ),
        Index("ix_conveyor_events_event_type", "event_type"),
        Index("ix_conveyor_events_occurred_at", "occurred_at"),
    )

    id: Mapped[int] = mapped_column(BigInteger, primary_key=True, autoincrement=True)
    sequence: Mapped[int] = mapped_column(
        BigInteger,
        nullable=False,
        unique=True,
        index=True,
    )
    tick: Mapped[int] = mapped_column(
        BigInteger,
        nullable=False,
        default=0,
        server_default=text("0"),
    )
    event_type: Mapped[str] = mapped_column(String(40), nullable=False)
    severity: Mapped[str] = mapped_column(
        String(20),
        nullable=False,
        default="INFO",
        server_default="INFO",
    )
    message: Mapped[str] = mapped_column(Text, nullable=False)
    item_id: Mapped[str | None] = mapped_column(
        String(64),
        nullable=True,
        index=True,
    )
    details: Mapped[dict[str, Any]] = mapped_column(
        JSONB,
        nullable=False,
        default=dict,
        server_default=text("'{}'::jsonb"),
    )
    occurred_at: Mapped[datetime] = mapped_column(
        DateTime(timezone=True),
        nullable=False,
        server_default=func.now(),
    )


class EquipmentStatus(Base):
    """Latest known state of one equipment component.

    ``state`` mirrors the domain ``ConveyorState`` enum. The timestamp is
    maintained by the ORM/repository layer; there is no database trigger.
    """

    __tablename__ = "equipment_status"
    __table_args__ = (
        CheckConstraint(
            f"state IN ({_sql_in_list(CONVEYOR_STATE_VALUES)})",
            name="ck_equipment_status_state",
        ),
    )

    component_name: Mapped[str] = mapped_column(String(64), primary_key=True)
    state: Mapped[str] = mapped_column(
        String(32),
        nullable=False,
        default="stopped",
        server_default="stopped",
    )
    last_changed_at: Mapped[datetime] = mapped_column(
        DateTime(timezone=True),
        nullable=False,
        server_default=func.now(),
        onupdate=func.now(),
    )


class SimulationState(Base):
    """Configuration and persisted state of the simulator singleton.

    PostgreSQL enforces ``id = 1`` so the table can never hold more than one row.
    The timestamp is maintained by the ORM/repository layer; there is no
    database trigger.
    """

    __tablename__ = "simulation_state"
    __table_args__ = (
        CheckConstraint(
            f"state IN ({_sql_in_list(CONVEYOR_STATE_VALUES)})",
            name="ck_simulation_state_state",
        ),
        CheckConstraint(
            "max_queue_size > 0",
            name="ck_simulation_state_max_queue_size",
        ),
        CheckConstraint("id = 1", name="ck_simulation_state_singleton"),
    )

    id: Mapped[int] = mapped_column(
        Integer,
        primary_key=True,
        autoincrement=False,
        default=1,
        server_default=text("1"),
    )
    state: Mapped[str] = mapped_column(
        String(32),
        nullable=False,
        default="stopped",
        server_default="stopped",
    )
    valid_zones: Mapped[list[str]] = mapped_column(
        JSONB,
        nullable=False,
        server_default=text("'[\"A\", \"B\", \"C\"]'::jsonb"),
    )
    max_queue_size: Mapped[int] = mapped_column(
        Integer,
        nullable=False,
        default=5,
        server_default=text("5"),
    )
    tick: Mapped[int] = mapped_column(
        BigInteger,
        nullable=False,
        default=0,
        server_default=text("0"),
    )
    updated_at: Mapped[datetime] = mapped_column(
        DateTime(timezone=True),
        nullable=False,
        server_default=func.now(),
        onupdate=func.now(),
    )
