CREATE TABLE IF NOT EXISTS services (
    id TEXT PRIMARY KEY,
    name TEXT NOT NULL,
    description TEXT NOT NULL,
    price_cents INTEGER NOT NULL CHECK (price_cents > 0),
    minutes INTEGER NOT NULL CHECK (minutes > 0 AND minutes % 30 = 0)
);

CREATE TABLE IF NOT EXISTS bookings (
    id INTEGER PRIMARY KEY,
    request_key TEXT NOT NULL UNIQUE,
    request_hash TEXT NOT NULL,
    customer TEXT NOT NULL,
    phone TEXT NOT NULL,
    services TEXT NOT NULL,
    price_cents INTEGER NOT NULL CHECK (price_cents > 0),
    minutes INTEGER NOT NULL CHECK (minutes > 0 AND minutes % 30 = 0),
    starts_at TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'booked' CHECK (status IN ('booked', 'cancelled'))
);

CREATE INDEX IF NOT EXISTS bookings_by_start ON bookings(starts_at, id);

CREATE TABLE IF NOT EXISTS slots (
    starts_at TEXT PRIMARY KEY,
    booking_id INTEGER NOT NULL REFERENCES bookings(id)
);

CREATE INDEX IF NOT EXISTS slots_by_booking ON slots(booking_id);

CREATE TABLE IF NOT EXISTS receptionist (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    password_hash TEXT NOT NULL,
    failed_attempts INTEGER NOT NULL DEFAULT 0,
    window_start INTEGER NOT NULL DEFAULT 0
);

INSERT OR IGNORE INTO services VALUES
    ('cut', 'Corte', 'Clássico, degradê ou o corte que combina com você.', 4500, 30),
    ('beard', 'Barba', 'Contorno e alinhamento para valorizar seu estilo.', 3000, 30),
    ('finish', 'Acabamento', 'Ajuste de nuca e contornos entre dois cortes.', 2000, 30);
