<?php

echo "=== Direct Database Table Creation ===\n";

try {
    // Create SQLite connection
    $dbPath = __DIR__ . '/database/database.sqlite';
    $pdo = new PDO("sqlite:$dbPath");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✅ Connected to SQLite database: $dbPath\n";
    
    // Create migrations table first
    $createMigrationsTable = "
        CREATE TABLE IF NOT EXISTS migrations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            migration VARCHAR(255) NOT NULL,
            batch INTEGER NOT NULL
        )
    ";
    
    $pdo->exec($createMigrationsTable);
    echo "✅ Created migrations table\n";
    
    // Define all tables with their SQL
    $tables = [
        'users' => "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) UNIQUE NOT NULL,
            email_verified_at TIMESTAMP NULL,
            password VARCHAR(255) NOT NULL,
            remember_token VARCHAR(100) NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )",
        
        'shipments' => "CREATE TABLE IF NOT EXISTS shipments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tracking_number VARCHAR(255) UNIQUE NOT NULL,
            sender_name VARCHAR(255) NOT NULL,
            sender_address TEXT NOT NULL,
            recipient_name VARCHAR(255) NOT NULL,
            recipient_address TEXT NOT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            weight DECIMAL(8,2) NULL,
            dimensions VARCHAR(255) NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )",
        
        'orders' => "CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_number VARCHAR(255) UNIQUE NOT NULL,
            customer_id INTEGER NULL,
            shipment_id INTEGER NULL,
            status VARCHAR(50) DEFAULT 'pending',
            total_amount DECIMAL(10,2) NOT NULL,
            order_date TIMESTAMP NOT NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL,
            FOREIGN KEY (shipment_id) REFERENCES shipments(id)
        )",
        
        'customers' => "CREATE TABLE IF NOT EXISTS customers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) UNIQUE NOT NULL,
            phone VARCHAR(20) NULL,
            address TEXT NULL,
            city VARCHAR(100) NULL,
            postal_code VARCHAR(20) NULL,
            country VARCHAR(100) NULL,
            customer_type VARCHAR(50) DEFAULT 'individual',
            is_active BOOLEAN DEFAULT 1,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )",
        
        'customer_search_indices' => "CREATE TABLE IF NOT EXISTS customer_search_indices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            search_terms TEXT NOT NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        )",
        
        'delivery_schedules' => "CREATE TABLE IF NOT EXISTS delivery_schedules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            shipment_id INTEGER NOT NULL,
            scheduled_date DATE NOT NULL,
            time_slot_id INTEGER NULL,
            route_plan_id INTEGER NULL,
            delivery_status VARCHAR(50) DEFAULT 'scheduled',
            driver_notes TEXT NULL,
            customer_notes TEXT NULL,
            estimated_duration INTEGER NULL,
            actual_delivery_time TIMESTAMP NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL,
            FOREIGN KEY (shipment_id) REFERENCES shipments(id)
        )",
        
        'delivery_time_slots' => "CREATE TABLE IF NOT EXISTS delivery_time_slots (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(255) NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            is_active BOOLEAN DEFAULT 1,
            max_deliveries INTEGER DEFAULT 10,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )",
        
        'route_plans' => "CREATE TABLE IF NOT EXISTS route_plans (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(255) NOT NULL,
            date DATE NOT NULL,
            driver_id INTEGER NULL,
            status VARCHAR(50) DEFAULT 'draft',
            start_location TEXT NULL,
            end_location TEXT NULL,
            estimated_duration INTEGER NULL,
            actual_duration INTEGER NULL,
            total_distance DECIMAL(8,2) NULL,
            notes TEXT NULL,
            created_at TIMESTAMP NULL,
            updated_at TIMESTAMP NULL
        )"
    ];
    
    $tablesCreated = 0;
    $batch = 1;
    
    foreach ($tables as $tableName => $sql) {
        echo "🔄 Creating table: $tableName\n";
        
        $pdo->exec($sql);
        echo "   ✅ Table '$tableName' created successfully\n";
        
        // Record in migrations table
        $migrationName = "manual_create_{$tableName}_table";
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO migrations (migration, batch) VALUES (?, ?)");
        $stmt->execute([$migrationName, $batch]);
        
        $tablesCreated++;
    }
    
    echo "\n=== Migration Summary ===\n";
    echo "✅ Total tables created: $tablesCreated\n";
    echo "✅ Database ready for use!\n";
    
    // Show all created tables
    $allTables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    echo "📋 All tables in database: " . implode(', ', $allTables) . "\n";
    
    // Show table counts
    echo "\n📊 Table Status:\n";
    foreach ($allTables as $table) {
        if ($table !== 'migrations') {
            $count = $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
            echo "   📋 $table: $count records\n";
        }
    }
    
} catch (Exception $e) {
    echo "❌ Migration error: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== Database Creation Complete ===\n";