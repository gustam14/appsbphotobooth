namespace SBPhotobooth.Core;

/// <summary>Booth-side sync: pulls the device bundle (events/templates) and pushes
/// unsynced sessions. Safe to call repeatedly — the API is idempotent per session id.</summary>
public sealed class SyncService
{
    private readonly ApiClient _api;
    private readonly LocalDb _db;

    public SyncService(ApiClient api, LocalDb db) { _api = api; _db = db; }

    public bool IsPaired => _api.DeviceToken != null && _api.DeviceId != null;

    public void RestorePairing()
    {
        _api.DeviceToken = _db.GetKv("device_token");
        _api.DeviceId = _db.GetKv("device_id");
    }

    public void SavePairing(string deviceId, string deviceToken)
    {
        _db.SetKv("device_id", deviceId); _db.SetKv("device_token", deviceToken);
        _api.DeviceId = deviceId; _api.DeviceToken = deviceToken;
    }

    /// <summary>Returns a human status line for the START shell sync pill.</summary>
    public async Task<string> SyncNowAsync()
    {
        if (!IsPaired) return "Not paired";
        try
        {
            var bundle = await _api.GetSyncBundleAsync();
            _db.UpsertEvents(bundle.Events);
            var pending = _db.UnsyncedSessions();
            if (pending.Count > 0)
            {
                var result = await _api.SyncSessionsAsync(pending.Select(s => new SessionSyncDto
                {
                    Id = s.Id, EventId = s.EventId, DeviceId = _api.DeviceId, Mode = s.Mode, LocalSequence = s.LocalSequence
                }));
                _db.MarkSynced(result.Accepted.Concat(result.Duplicates));
                if (result.Errors.Count > 0) return $"Synced with {result.Errors.Count} error(s) — will retry";
            }
            return "Synced " + DateTime.Now.ToString("HH:mm");
        }
        catch (Exception ex) { return "Offline — " + ex.Message.Split(':')[0]; }
    }
}
