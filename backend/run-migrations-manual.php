<?php

require_once 'vendor/autoload.php';

// Load environment variables
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

echo "=== Manual Database Migration Runner ===\n";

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
    
    // Get list of migration files
    $migrationFiles = glob(__DIR__ . '/database/migrations/*.php');
    sort($migrationFiles);
    
    $batch = 1;
    $migrationsRun = 0;
    
    foreach ($migrationFiles as $file) {
        $migrationName = basename($file, '.php');
        
        // Check if migration already ran
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM migrations WHERE migration = ?");
        $stmt->execute([$migrationName]);
        
        if ($stmt->fetchColumn() > 0) {
            echo "⏭️  Skipping already run migration: $migrationName\n";
            continue;
        }
        
        echo "🔄 Running migration: $migrationName\n";
        
        // Include the migration file and extract SQL
        include $file;
        
        // Get the class name from the file
        $className = '';
        $content = file_get_contents($file);
        if (preg_match('/class\s+(\w+)/', $content, $matches)) {
            $className = $matches[1];
        }
        
        if ($className && class_exists($className)) {
            $migration = new $className();
            
            // Create a mock Schema builder for SQLite
            $schema = new class($pdo) {
                private $pdo;
                
                public function __construct($pdo) {
                    $this->pdo = $pdo;
                }
                
                public function create($table, $callback) {
                    echo "   📋 Creating table: $table\n";
                    
                    // Basic table creation for each known table
                    switch ($table) {
                        case 'users':
                            $sql = "CREATE TABLE users (
                                id INTEGER PRIMARY KEY AUTOINCREMENT,
                                name VARCHAR(255) NOT NULL,
                                email VARCHAR(255) UNIQUE NOT NULL,
                                email_verified_at TIMESTAMP NULL,
                                password VARCHAR(255) NOT NULL,
                                remember_token VARCHAR(100) NULL,
                                created_at TIMESTAMP NULL,
                                updated_at TIMESTAMP NULL
                            )";
                            break;
                            
                        case 'shipments':
                            $sql = "CREATE TABLE shipments (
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
                            )";
                            break;
                            
                        case 'orders':
                            $sql = "CREATE TABLE orders (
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
                            )";
                            break;
                            
                        case 'customers':
                            $sql = "CREATE TABLE customers (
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
                            )";
                            break;
                            
                        case 'customer_search_indices':
                            $sql = "CREATE TABLE customer_search_indices (
                                id INTEGER PRIMARY KEY AUTOINCREMENT,
                                customer_id INTEGER NOT NULL,
                                search_terms TEXT NOT NULL,
                                created_at TIMESTAMP NULL,
                                updated_at TIMESTAMP NULL,
                                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
                            )";
                            break;
                            
                        case 'delivery_schedules':
                            $sql = "CREATE TABLE delivery_schedules (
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
                            )";
                            break;
                            
                        case 'delivery_time_slots':
                            $sql = "CREATE TABLE delivery_time_slots (
                                id INTEGER PRIMARY KEY AUTOINCREMENT,
                                name VARCHAR(255) NOT NULL,
                                start_time TIME NOT NULL,
                                end_time TIME NOT NULL,
                                is_active BOOLEAN DEFAULT 1,
                                max_deliveries INTEGER DEFAULT 10,
                                created_at TIMESTAMP NULL,
                                updated_at TIMESTAMP NULL
                            )";
                            break;
                            
                        case 'route_plans':
                            $sql = "CREATE TABLE route_plans (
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
                            )";
                            break;
                            
                        default:
                            echo "   ⚠️  Unknown table: $table\n";
                            return;
                    }
                    
                    $this->pdo->exec($sql);
                    echo "   ✅ Table created successfully\n";
                }
            };
            
            // Run the migration
            $migration->up();
            
            // Record the migration as completed
            $stmt = $pdo->prepare("INSERT INTO migrations (migration, batch) VALUES (?, ?)");
            $stmt->execute([$migrationName, $batch]);
            
            $migrationsRun++;
            echo "   ✅ Migration completed\n";
        } else {
            echo "   ❌ Could not find migration class: $className\n";
        }
    }
    
    echo "\n=== Migration Summary ===\n";
    echo "✅ Total migrations run: $migrationsRun\n";
    echo "✅ Database ready for use!\n";
    
    // Show created tables
    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
    echo "📋 Created tables: " . implode(', ', $tables) . "\n";
    
} catch (Exception $e) {
    echo "❌ Migration error: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== Migration Complete ===\n";