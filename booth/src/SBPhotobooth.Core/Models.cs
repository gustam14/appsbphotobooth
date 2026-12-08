using System.Text.Json.Serialization;

namespace SBPhotobooth.Core;

/// <summary>DTOs matching the canonical /api/v1 contracts (architecture.md; the PHP
/// production backend is the reference implementation — see BUG-008).</summary>
public sealed class EventDto
{
    [JsonPropertyName("id")] public string Id { get; set; } = "";
    [JsonPropertyName("name")] public string Name { get; set; } = "";
    [JsonPropertyName("starts_at")] public string? StartsAt { get; set; }
    [JsonPropertyName("status")] public string Status { get; set; } = "draft";
}

public sealed class SyncBundleDto
{
    [JsonPropertyName("events")] public List<EventDto> Events { get; set; } = new();
    [JsonPropertyName("templates")] public List<JsonElementDto> Templates { get; set; } = new();
}

/// <summary>Opaque JSON holder for template rows (shape owned by the template editor, M2+).</summary>
public sealed class JsonElementDto
{
    [JsonPropertyName("id")] public string Id { get; set; } = "";
    [JsonPropertyName("name")] public string Name { get; set; } = "";
}

public sealed class SessionSyncDto
{
    [JsonPropertyName("id")] public string Id { get; set; } = "";
    [JsonPropertyName("event_id")] public string EventId { get; set; } = "";
    [JsonPropertyName("device_id")] public string? DeviceId { get; set; }
    [JsonPropertyName("mode")] public string Mode { get; set; } = "photo";
    [JsonPropertyName("local_sequence")] public int LocalSequence { get; set; }
    [JsonPropertyName("captures")] public List<CaptureSyncDto> Captures { get; set; } = new();
}

public sealed class CaptureSyncDto
{
    [JsonPropertyName("id")] public string Id { get; set; } = "";
    [JsonPropertyName("type")] public string Type { get; set; } = "photo";
    [JsonPropertyName("url")] public string? Url { get; set; }
}

public sealed class SyncResultDto
{
    [JsonPropertyName("accepted")] public List<string> Accepted { get; set; } = new();
    [JsonPropertyName("duplicates")] public List<string> Duplicates { get; set; } = new();
    [JsonPropertyName("errors")] public List<SyncErrorDto> Errors { get; set; } = new();
}

public sealed class SyncErrorDto
{
    [JsonPropertyName("id")] public string Id { get; set; } = "";
    [JsonPropertyName("error")] public string Error { get; set; } = "";
}

public sealed class DeviceCodeDto
{
    [JsonPropertyName("code")] public string Code { get; set; } = "";
    [JsonPropertyName("expires_in_minutes")] public int ExpiresInMinutes { get; set; }
}

/// <summary>Local booth session record (SQLite booth_sessions mirror).</summary>
public sealed class LocalCapture
{
    public string Id { get; set; } = "";
    public string SessionId { get; set; } = "";
    public string Path { get; set; } = "";
    public int SequenceIndex { get; set; }
}

public sealed class LocalSession
{
    public string Id { get; set; } = Guid.NewGuid().ToString();
    public string EventId { get; set; } = "";
    public string Mode { get; set; } = "photo";
    public int LocalSequence { get; set; }
    public List<string> CapturePaths { get; set; } = new();
    public bool Synced { get; set; }
}
