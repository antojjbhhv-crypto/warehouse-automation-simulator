"""Domain enums used by the warehouse simulation."""

from enum import StrEnum


class ConveyorState(StrEnum):
    STOPPED = "stopped"
    RUNNING = "running"
    JAMMED = "jammed"
    EMERGENCY_STOP = "emergency_stop"


class ItemState(StrEnum):
    WAITING = "waiting"
    SORTED = "sorted"
    REJECTED = "rejected"


class EventType(StrEnum):
    CONVEYOR_STARTED = "conveyor_started"
    CONVEYOR_STOPPED = "conveyor_stopped"
    ITEM_QUEUED = "item_queued"
    SENSOR_TRIGGERED = "sensor_triggered"
    ITEM_SCANNED = "item_scanned"
    ITEM_SORTED = "item_sorted"
    ITEM_REJECTED = "item_rejected"
    JAM_DETECTED = "jam_detected"
    EMERGENCY_STOP = "emergency_stop"
    FAULT_RESET = "fault_reset"
