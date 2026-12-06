"""Persistence operations for simulator and equipment state."""

from __future__ import annotations

from sqlalchemy.orm import Session

from warehouse_automation.persistence.models import (
    EquipmentStatus,
    SimulationState,
)


class StateRepository:
    """Read and write access to singleton and equipment state.

    ``merge()`` is a read-then-write upsert, not an atomic PostgreSQL
    ``INSERT ... ON CONFLICT``. The single-writer service lock is what prevents
    concurrent writes here.
    """

    def __init__(self, session: Session) -> None:
        self._session = session

    def get_simulation_state(self) -> SimulationState | None:
        """Return the singleton simulator state row, or ``None``."""
        return self._session.get(SimulationState, 1)

    def save_simulation_state(self, state: SimulationState) -> SimulationState:
        """Upsert the singleton simulator state row and flush."""
        saved = self._session.merge(state)
        self._session.flush()
        return saved

    def get_equipment_status(self, component_name: str) -> EquipmentStatus | None:
        """Return the latest status of one component, or ``None``."""
        return self._session.get(EquipmentStatus, component_name)

    def save_equipment_status(self, status: EquipmentStatus) -> EquipmentStatus:
        """Upsert the status of one component and flush."""
        saved = self._session.merge(status)
        self._session.flush()
        return saved