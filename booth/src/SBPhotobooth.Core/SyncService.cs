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

    /// <summary>Uploads web copies of captures that are not in the cloud gallery yet.
    /// Runs over ALL local captures (not just unsynced sessions) so sessions taken
    /// before media upload existed get their photos too. A kv flag per capture makes
    /// it idempotent; failures are simply retried on the next sync.</summary>
    public async Task<int> UploadPendingMediaAsync()
    {
        var done = 0;
        foreach (var cap in _db.AllCaptures())
        {
            if (_db.GetKv("uploaded:" + cap.Id) != null) continue;
            try
            {
                if (!File.Exists(cap.Path)) { _db.SetKv("uploaded:" + cap.Id, "missing"); continue; }
                var web = WebCopy.Make(await File.ReadAllBytesAsync(cap.Path));
                var url = await _api.UploadMediaAsync(cap.SessionId, cap.Id, web);
                _db.SetKv("uploaded:" + cap.Id, url);
                done++;
            }
            catch { /* offline or server error: leave unflagged, retry next sync */ }
        }
        return done;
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
                    Id = s.Id, EventId = s.EventId, DeviceId = _api.DeviceId, Mode = s.Mode, LocalSequence = s.LocalSequence,
                    Captures = _db.GetCaptures(s.Id).Select(c => new CaptureSyncDto { Id = c.Id, Type = "photo" }).ToList()
                }));
                _db.MarkSynced(result.Accepted.Concat(result.Duplicates));
                if (result.Errors.Count > 0) return $"Synced with {result.Errors.Count} error(s) — will retry";
            }
            var uploaded = await UploadPendingMediaAsync();
            var stamp = "Synced " + DateTime.Now.ToString("HH:mm");
            return uploaded > 0 ? $"{stamp} · {uploaded} photo(s) uploaded" : stamp;
        }
        catch (Exception ex) { return "Offline — " + ex.Message.Split(':')[0]; }
    }
}
