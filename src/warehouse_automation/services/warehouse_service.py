"""Application service joining the simulator with PostgreSQL transactions."""

from __future__ import annotations

import threading
from collections.abc import Callable
from dataclasses import dataclass
from datetime import datetime

from warehouse_automation.domain.enums import ConveyorState, EventType, ItemState
from warehouse_automation.domain.models import (
    Conveyor,
    ItemNotFoundError,
    QueueCapacityExceeded,
    SimulationEvent,
    WarehouseItem,
)
from warehouse_automation.persistence.models import (
    ConveyorEvent,
    EquipmentStatus,
    SimulationState,
    SortingOperation,
    WarehouseItemRecord,
)
from warehouse_automation.persistence.repositories import (
    EventsRepository,
    ItemFilters,
    ItemsRepository,
    OperationEntry,
    OperationFilters,
    OperationsRepository,
    StateRepository,
)
from warehouse_automation.persistence.unit_of_work import UnitOfWork
from warehouse_automation.simulator.engine import (
    SimulatorSnapshot,
    WarehouseSimulator,
)

CONVEYOR_COMPONENT = "conveyor"
ERROR_EVENTS = frozenset({EventType.JAM_DETECTED, EventType.EMERGENCY_STOP})
WARNING_EVENTS = frozenset({EventType.FAULT_RESET})


@dataclass(frozen=True, slots=True)
class WarehouseConfig:
    """Read-only configuration exposed to the API."""

    valid_zones: tuple[str, ...]
    max_queue_size: int


@dataclass(frozen=True, slots=True)
class WarehouseStatus:
    """Read-only conveyor and queue status exposed to the API."""

    conveyor_state: ConveyorState
    tick: int
    pending_item_ids: tuple[str, ...]
    processed_items: int


@dataclass(frozen=True, slots=True)
class WarehouseItemView:
    """Read-only projection of one persisted warehouse item."""

    item_id: str
    barcode: str
    requested_zone: str
    assigned_zone: str | None
    status: ItemState
    queue_sequence: int
    created_at: datetime


@dataclass(frozen=True, slots=True)
class WarehouseItemPage:
    """One page of persisted warehouse items."""

    items: tuple[WarehouseItemView, ...]
    total: int
    limit: int
    offset: int


@dataclass(frozen=True, slots=True)
class SortingOperationView:
    """Read-only projection of one persisted sorting operation."""

    id: int
    item_id: str
    barcode: str
    requested_zone: str
    assigned_zone: str
    result: ItemState
    processed_at: datetime


@dataclass(frozen=True, slots=True)
class SortingOperationPage:
    """One filtered page of persisted sorting operations."""

    operations: tuple[SortingOperationView, ...]
    total: int
    limit: int
    offset: int


@dataclass(frozen=True, slots=True)
class OperationQuery:
    """Filters and pagination for sorting operation history."""

    item_id: str | None = None
    barcode: str | None = None
    result: str | None = None
    requested_zone: str | None = None
    assigned_zone: str | None = None
    processed_from: datetime | None = None
    processed_to: datetime | None = None
    limit: int = 50
    offset: int = 0


@dataclass(frozen=True, slots=True)
class ItemQuery:
    """Filters and pagination for warehouse item reads."""

    q: str | None = None
    status: ItemState | None = None
    requested_zone: str | None = None
    assigned_zone: str | None = None
    limit: int = 50
    offset: int = 0


class WarehouseService:
    """Coordinate the in-memory simulator with one PostgreSQL transaction."""

    def __init__(
        self,
        simulator: WarehouseSimulator,
        *,
        unit_of_work_factory: Callable[[], UnitOfWork] = UnitOfWork,
        lock: threading.Lock | None = None,
    ) -> None:
        self._simulator = simulator
        self._unit_of_work_factory = unit_of_work_factory
        self._lock = lock if lock is not None else threading.Lock()

    def get_config(self) -> WarehouseConfig:
        """Return the configured lanes and queue capacity."""
        with self._lock:
            return WarehouseConfig(
                valid_zones=tuple(sorted(self._simulator.valid_zones)),
                max_queue_size=self._simulator.conveyor.max_queue_size,
            )

    def get_status(self) -> WarehouseStatus:
        """Return a consistent snapshot of conveyor state and queue."""
        with self._lock:
            return WarehouseStatus(
                conveyor_state=self._simulator.conveyor.state,
                tick=self._simulator.tick,
                pending_item_ids=self._simulator.pending_item_ids,
                processed_items=self._simulator.conveyor.processed_items,
            )

    def list_events(
        self,
        *,
        limit: int = 100,
        since_sequence: int = 0,
    ) -> tuple[SimulationEvent, ...]:
        """Return persisted events after a sequence, oldest first."""
        with self._lock:
            with self._unit_of_work_factory() as uow:
                records = EventsRepository(uow.session).list_after(
                    since_sequence=since_sequence,
                    limit=limit,
                )
                return tuple(self._event_view(record) for record in records)

    def list_items(
        self,
        query: ItemQuery | None = None,
    ) -> WarehouseItemPage:
        """Return one filtered page of persisted warehouse items."""
        query = ItemQuery() if query is None else query
        filters = ItemFilters(
            q=query.q,
            status=query.status,
            requested_zone=query.requested_zone,
            assigned_zone=query.assigned_zone,
        )
        with self._lock:
            with self._unit_of_work_factory() as uow:
                records, total = ItemsRepository(uow.session).list_page(
                    limit=query.limit,
                    offset=query.offset,
                    filters=filters,
                )
                return WarehouseItemPage(
                    items=tuple(self._item_view(record) for record in records),
                    total=total,
                    limit=query.limit,
                    offset=query.offset,
                )

    def get_item(self, item_id: str) -> WarehouseItemView:
        """Return one persisted warehouse item by ID."""
        with self._lock:
            with self._unit_of_work_factory() as uow:
                record = ItemsRepository(uow.session).get_by_id(item_id)
                if record is None:
                    raise ItemNotFoundError(item_id)
                return self._item_view(record)

    def list_sorting_operations(
        self,
        query: OperationQuery | None = None,
    ) -> SortingOperationPage:
        """Return one filtered page of persisted sorting operations."""
        query = OperationQuery() if query is None else query
        filters = OperationFilters(
            item_id=query.item_id,
            barcode=query.barcode,
            result=query.result,
            requested_zone=query.requested_zone,
            assigned_zone=query.assigned_zone,
            processed_from=query.processed_from,
            processed_to=query.processed_to,
        )
        with self._lock:
            with self._unit_of_work_factory() as uow:
                entries, total = OperationsRepository(uow.session).list_page(
                    limit=query.limit,
                    offset=query.offset,
                    filters=filters,
                )
                return SortingOperationPage(
                    operations=tuple(
                        self._operation_view(entry) for entry in entries
                    ),
                    total=total,
                    limit=query.limit,
                    offset=query.offset,
                )

    def list_item_operations(
        self,
        item_id: str,
    ) -> tuple[SortingOperationView, ...]:
        """Return all persisted operations for one item, oldest first."""
        with self._lock:
            with self._unit_of_work_factory() as uow:
                if ItemsRepository(uow.session).get_by_id(item_id) is None:
                    raise ItemNotFoundError(item_id)
                entries = OperationsRepository(uow.session).list_for_item(item_id)
                return tuple(
                    self._operation_view(entry) for entry in entries
                )

    def add_item(self, item: WarehouseItem) -> WarehouseItem:
        """Add an item to the simulator and persist it inside one transaction."""
        with self._lock:
            snapshot = self._simulator.snapshot()
            try:
                self._simulator.add_item(item)
            except QueueCapacityExceeded:
                self._persist_after_domain_error(snapshot)
                raise
            except Exception:
                self._simulator.restore(snapshot)
                raise

            try:
                with self._unit_of_work_factory() as uow:
                    ItemsRepository(uow.session).add(self._item_record(item))
                    self._save_new_events(uow, snapshot.sequence)
                    self._save_state(uow)
            except Exception:
                self._simulator.restore(snapshot)
                raise
            self._simulator.clear_events()
            return item

    def step(self) -> WarehouseItem | None:
        """Process the next waiting item and persist all related changes."""
        with self._lock:
            snapshot = self._simulator.snapshot()
            try:
                item = self._simulator.step()
            except Exception:
                self._simulator.restore(snapshot)
                raise

            if item is None:
                try:
                    with self._unit_of_work_factory() as uow:
                        self._save_state(uow)
                except Exception:
                    self._simulator.restore(snapshot)
                    raise
                self._simulator.clear_events()
                return None

            try:
                with self._unit_of_work_factory() as uow:
                    ItemsRepository(uow.session).update_status(
                        item.item_id,
                        item.state.value,
                        assigned_zone=item.assigned_zone,
                    )
                    OperationsRepository(uow.session).add(
                        SortingOperation(
                            item_id=item.item_id,
                            requested_zone=item.destination_zone,
                            assigned_zone=item.assigned_zone or "REJECT",
                            result=item.state.value,
                        )
                    )
                    self._save_new_events(uow, snapshot.sequence)
                    self._save_state(uow)
            except Exception:
                self._simulator.restore(snapshot)
                raise
            self._simulator.clear_events()
            return item

    def start(self) -> None:
        """Start the conveyor and persist the new state."""
        self._run_state_operation(self._simulator.start)

    def stop(self) -> None:
        """Stop the conveyor and persist the new state."""
        self._run_state_operation(self._simulator.stop)

    def emergency_stop(self, *, reason: str = "Emergency stop activated") -> None:
        """Activate the emergency stop and persist the new state."""
        self._run_state_operation(
            lambda: self._simulator.emergency_stop(reason=reason)
        )

    def reset_fault(self) -> None:
        """Reset a jam or emergency stop and persist the new state."""
        self._run_state_operation(self._simulator.reset_fault)

    def restore(self) -> None:
        """Rebuild simulator state from PostgreSQL after application startup."""
        with self._lock:
            snapshot = self._simulator.snapshot()
            try:
                with self._unit_of_work_factory() as uow:
                    state_repo = StateRepository(uow.session)
                    state = state_repo.get_simulation_state()
                    equipment = state_repo.get_equipment_status(CONVEYOR_COMPONENT)
                    records = ItemsRepository(uow.session).list_all()
                    events_repo = EventsRepository(uow.session)
                    sequence = events_repo.max_sequence()
                    persisted_tick = events_repo.max_tick()
                    conveyor_state = self._restored_conveyor_state(state, equipment)

                    if state is None:
                        valid_zones = self._simulator.valid_zones
                        max_queue_size = self._simulator.conveyor.max_queue_size
                    else:
                        valid_zones = frozenset(state.valid_zones)
                        max_queue_size = state.max_queue_size

                    items = {
                        record.item_id: self._domain_item(record)
                        for record in records
                    }
                    queue = tuple(
                        record.item_id
                        for record in records
                        if record.status == ItemState.WAITING.value
                    )
                    processed_items = sum(
                        1
                        for record in records
                        if record.status != ItemState.WAITING.value
                    )
                    restored = SimulatorSnapshot(
                        valid_zones=valid_zones,
                        conveyor=Conveyor(
                            state=conveyor_state,
                            max_queue_size=max_queue_size,
                            processed_items=processed_items,
                        ),
                        queue=queue,
                        items=items,
                        events=(),
                        tick=max(
                            state.tick if state is not None else 0,
                            persisted_tick,
                        ),
                        sequence=sequence,
                    )
                    self._simulator.restore(restored)
                    self._save_state(uow)
            except Exception:
                self._simulator.restore(snapshot)
                raise

    def _run_state_operation(self, operation: Callable[[], None]) -> None:
        with self._lock:
            snapshot = self._simulator.snapshot()
            try:
                operation()
            except Exception:
                self._simulator.restore(snapshot)
                raise

            try:
                with self._unit_of_work_factory() as uow:
                    self._save_new_events(uow, snapshot.sequence)
                    self._save_state(uow)
            except Exception:
                self._simulator.restore(snapshot)
                raise
            self._simulator.clear_events()

    def _persist_after_domain_error(self, snapshot: SimulatorSnapshot) -> None:
        try:
            with self._unit_of_work_factory() as uow:
                self._save_new_events(uow, snapshot.sequence)
                self._save_state(uow)
        except Exception:
            self._simulator.restore(snapshot)
            raise
        self._simulator.clear_events()

    def _save_new_events(self, uow: UnitOfWork, after_sequence: int) -> None:
        events_repo = EventsRepository(uow.session)
        for event in self._simulator.events:
            if event.sequence > after_sequence:
                events_repo.add(self._event_record(event))

    def _save_state(self, uow: UnitOfWork) -> None:
        state_repo = StateRepository(uow.session)
        state = state_repo.get_simulation_state()
        if state is None:
            state = SimulationState(id=1)
        state.state = self._simulator.conveyor.state.value
        state.valid_zones = sorted(self._simulator.valid_zones)
        state.max_queue_size = self._simulator.conveyor.max_queue_size
        state.tick = self._simulator.tick
        state_repo.save_simulation_state(state)

        equipment = state_repo.get_equipment_status(CONVEYOR_COMPONENT)
        if equipment is None:
            equipment = EquipmentStatus(component_name=CONVEYOR_COMPONENT)
        equipment.state = self._simulator.conveyor.state.value
        state_repo.save_equipment_status(equipment)

    @staticmethod
    def _event_record(event: SimulationEvent) -> ConveyorEvent:
        return ConveyorEvent(
            sequence=event.sequence,
            tick=event.tick,
            event_type=event.event_type.value,
            severity=WarehouseService._severity(event.event_type),
            message=event.message,
            item_id=event.item_id,
            details=event.details,
        )

    @staticmethod
    def _severity(event_type: EventType) -> str:
        if event_type in ERROR_EVENTS:
            return "ERROR"
        if event_type in WARNING_EVENTS:
            return "WARNING"
        return "INFO"

    @staticmethod
    def _item_record(item: WarehouseItem) -> WarehouseItemRecord:
        return WarehouseItemRecord(
            item_id=item.item_id,
            barcode=item.barcode,
            requested_zone=item.destination_zone,
            status=item.state.value,
            assigned_zone=item.assigned_zone,
        )

    @staticmethod
    def _domain_item(record: WarehouseItemRecord) -> WarehouseItem:
        return WarehouseItem(
            item_id=record.item_id,
            barcode=record.barcode,
            destination_zone=record.requested_zone,
            state=ItemState(record.status),
            assigned_zone=record.assigned_zone,
        )

    @staticmethod
    def _item_view(record: WarehouseItemRecord) -> WarehouseItemView:
        return WarehouseItemView(
            item_id=record.item_id,
            barcode=record.barcode,
            requested_zone=record.requested_zone,
            assigned_zone=record.assigned_zone,
            status=ItemState(record.status),
            queue_sequence=record.queue_sequence,
            created_at=record.created_at,
        )

    @staticmethod
    def _event_view(record: ConveyorEvent) -> SimulationEvent:
        return SimulationEvent(
            sequence=record.sequence,
            tick=record.tick,
            event_type=EventType(record.event_type),
            message=record.message,
            item_id=record.item_id,
            details=dict(record.details or {}),
        )

    @staticmethod
    def _operation_view(entry: OperationEntry) -> SortingOperationView:
        return SortingOperationView(
            id=entry.id,
            item_id=entry.item_id,
            barcode=entry.barcode,
            requested_zone=entry.requested_zone,
            assigned_zone=entry.assigned_zone,
            result=ItemState(entry.result),
            processed_at=entry.processed_at,
        )

    @staticmethod
    def _restored_conveyor_state(
        state: SimulationState | None,
        equipment: EquipmentStatus | None,
    ) -> ConveyorState:
        if equipment is not None:
            raw_state = equipment.state
        elif state is not None:
            raw_state = state.state
        else:
            return ConveyorState.STOPPED

        if raw_state == ConveyorState.RUNNING.value:
            return ConveyorState.STOPPED
        try:
            return ConveyorState(raw_state)
        except ValueError:
            return ConveyorState.STOPPED