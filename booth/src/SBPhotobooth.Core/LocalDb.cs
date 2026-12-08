using Microsoft.Data.Sqlite;

namespace SBPhotobooth.Core;

/// <summary>Offline-first local store (SQLite). Every session is written here FIRST;
/// sync is a queue on top, never a blocker for guests (architecture hard rule).</summary>
public sealed class LocalDb
{
    private readonly string _conn;

    public LocalDb(string dbPath)
    {
        Directory.CreateDirectory(Path.GetDirectoryName(dbPath)!);
        _conn = $"Data Source={dbPath}";
        using var c = new SqliteConnection(_conn); c.Open();
        using var cmd = c.CreateCommand();
        cmd.CommandText = """
            CREATE TABLE IF NOT EXISTS events (id TEXT PRIMARY KEY, name TEXT NOT NULL, starts_at TEXT, status TEXT NOT NULL DEFAULT 'draft');
            CREATE TABLE IF NOT EXISTS booth_sessions (id TEXT PRIMARY KEY, event_id TEXT NOT NULL, mode TEXT NOT NULL DEFAULT 'photo',
              local_sequence INTEGER NOT NULL, synced INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT (datetime('now')));
            CREATE TABLE IF NOT EXISTS captures (id TEXT PRIMARY KEY, session_id TEXT NOT NULL, path TEXT NOT NULL, sequence_index INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS kv (key TEXT PRIMARY KEY, value TEXT);
            """;
        cmd.ExecuteNonQuery();
    }

    private SqliteConnection Open() { var c = new SqliteConnection(_conn); c.Open(); return c; }

    public void UpsertEvents(IEnumerable<EventDto> events)
    {
        using var c = Open(); using var tx = c.BeginTransaction();
        foreach (var e in events)
        {
            using var cmd = c.CreateCommand();
            cmd.CommandText = "INSERT INTO events (id,name,starts_at,status) VALUES ($id,$n,$s,$st) ON CONFLICT(id) DO UPDATE SET name=$n, starts_at=$s, status=$st";
            cmd.Parameters.AddWithValue("$id", e.Id); cmd.Parameters.AddWithValue("$n", e.Name);
            cmd.Parameters.AddWithValue("$s", (object?)e.StartsAt ?? DBNull.Value); cmd.Parameters.AddWithValue("$st", e.Status);
            cmd.ExecuteNonQuery();
        }
        tx.Commit();
    }

    public List<EventDto> ListEvents()
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "SELECT id,name,starts_at,status FROM events ORDER BY name";
        using var r = cmd.ExecuteReader(); var list = new List<EventDto>();
        while (r.Read()) list.Add(new EventDto { Id = r.GetString(0), Name = r.GetString(1), StartsAt = r.IsDBNull(2) ? null : r.GetString(2), Status = r.GetString(3) });
        return list;
    }

    public int NextSequence(string eventId)
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "SELECT COALESCE(MAX(local_sequence),0)+1 FROM booth_sessions WHERE event_id=$e";
        cmd.Parameters.AddWithValue("$e", eventId);
        return Convert.ToInt32(cmd.ExecuteScalar());
    }

    public void SaveSession(LocalSession s)
    {
        using var c = Open(); using var tx = c.BeginTransaction();
        using (var cmd = c.CreateCommand())
        {
            cmd.CommandText = "INSERT INTO booth_sessions (id,event_id,mode,local_sequence) VALUES ($id,$e,$m,$q)";
            cmd.Parameters.AddWithValue("$id", s.Id); cmd.Parameters.AddWithValue("$e", s.EventId);
            cmd.Parameters.AddWithValue("$m", s.Mode); cmd.Parameters.AddWithValue("$q", s.LocalSequence);
            cmd.ExecuteNonQuery();
        }
        for (var i = 0; i < s.CapturePaths.Count; i++)
        {
            using var cmd = c.CreateCommand();
            cmd.CommandText = "INSERT INTO captures (id,session_id,path,sequence_index) VALUES ($id,$s,$p,$i)";
            cmd.Parameters.AddWithValue("$id", Guid.NewGuid().ToString()); cmd.Parameters.AddWithValue("$s", s.Id);
            cmd.Parameters.AddWithValue("$p", s.CapturePaths[i]); cmd.Parameters.AddWithValue("$i", i);
            cmd.ExecuteNonQuery();
        }
        tx.Commit();
    }

    public List<LocalSession> UnsyncedSessions()
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "SELECT id,event_id,mode,local_sequence FROM booth_sessions WHERE synced=0 ORDER BY created_at";
        using var r = cmd.ExecuteReader(); var list = new List<LocalSession>();
        while (r.Read()) list.Add(new LocalSession { Id = r.GetString(0), EventId = r.GetString(1), Mode = r.GetString(2), LocalSequence = r.GetInt32(3) });
        return list;
    }

    public List<LocalCapture> GetCaptures(string sessionId)
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "SELECT id,path,sequence_index FROM captures WHERE session_id=$s ORDER BY sequence_index";
        cmd.Parameters.AddWithValue("$s", sessionId);
        using var r = cmd.ExecuteReader(); var list = new List<LocalCapture>();
        while (r.Read()) list.Add(new LocalCapture { Id = r.GetString(0), SessionId = sessionId, Path = r.GetString(1), SequenceIndex = r.GetInt32(2) });
        return list;
    }

    public List<LocalCapture> AllCaptures()
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "SELECT id,session_id,path,sequence_index FROM captures ORDER BY session_id, sequence_index";
        using var r = cmd.ExecuteReader(); var list = new List<LocalCapture>();
        while (r.Read()) list.Add(new LocalCapture { Id = r.GetString(0), SessionId = r.GetString(1), Path = r.GetString(2), SequenceIndex = r.GetInt32(3) });
        return list;
    }

    public void MarkSynced(IEnumerable<string> sessionIds)
    {
        using var c = Open(); using var tx = c.BeginTransaction();
        foreach (var id in sessionIds)
        {
            using var cmd = c.CreateCommand();
            cmd.CommandText = "UPDATE booth_sessions SET synced=1 WHERE id=$id";
            cmd.Parameters.AddWithValue("$id", id); cmd.ExecuteNonQuery();
        }
        tx.Commit();
    }

    public string? GetKv(string key)
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "SELECT value FROM kv WHERE key=$k"; cmd.Parameters.AddWithValue("$k", key);
        return cmd.ExecuteScalar() as string;
    }

    public void SetKv(string key, string value)
    {
        using var c = Open(); using var cmd = c.CreateCommand();
        cmd.CommandText = "INSERT INTO kv (key,value) VALUES ($k,$v) ON CONFLICT(key) DO UPDATE SET value=$v";
        cmd.Parameters.AddWithValue("$k", key); cmd.Parameters.AddWithValue("$v", value); cmd.ExecuteNonQuery();
    }
}
