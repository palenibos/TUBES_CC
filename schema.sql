-- schema.sql (SQL Server / Azure SQL Database Edition)
-- Note: Azure SQL Database is already created via Azure Portal (free-sql-db-3898895). 
-- This script creates the tables and seeds default categories.

-- 1. Create categories table if not exists
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[categories]') AND type in (N'U'))
BEGIN
    CREATE TABLE [categories] (
        [id] VARCHAR(50) NOT NULL PRIMARY KEY,
        [name] VARCHAR(100) NOT NULL,
        [icon] NVARCHAR(10) NOT NULL, -- NVARCHAR to support emoji unicode icons
        [color] VARCHAR(20) NOT NULL
    );
END;

-- 2. Create transactions table if not exists
IF NOT EXISTS (SELECT * FROM sys.objects WHERE object_id = OBJECT_ID(N'[transactions]') AND type in (N'U'))
BEGIN
    CREATE TABLE [transactions] (
        [id] VARCHAR(50) NOT NULL PRIMARY KEY,
        [type] VARCHAR(10) NOT NULL CHECK ([type] IN ('income', 'expense')), -- CHECK constraint replacement for MySQL ENUM
        [amount] DECIMAL(15, 2) NOT NULL,
        [category_id] VARCHAR(50) NULL,
        [date] DATE NOT NULL,
        [note] NVARCHAR(255) NULL, -- NVARCHAR to support unicode notes
        CONSTRAINT [fk_transactions_categories] 
            FOREIGN KEY ([category_id]) 
            REFERENCES [categories] ([id]) 
            ON DELETE SET NULL
    );
END;

-- 3. Seed default categories if empty
IF NOT EXISTS (SELECT * FROM [categories])
BEGIN
    -- Unicode string literal prefix N'...' is required for SQL Server to preserve emoji characters
    INSERT INTO [categories] ([id], [name], [icon], [color]) VALUES
    ('cat-makanan', 'Makanan & Minuman', N'🍔', '#f59e0b'),
    ('cat-belanja', 'Belanja', N'🛍️', '#ec4899'),
    ('cat-gaji', 'Gaji & Pendapatan', N'💼', '#10b981'),
    ('cat-transport', 'Transportasi', N'🚗', '#3b82f6'),
    ('cat-hiburan', 'Hiburan', N'🎬', '#8b5cf6'),
    ('cat-tagihan', 'Tagihan & Listrik', N'⚡', '#f43f5e');
END;
