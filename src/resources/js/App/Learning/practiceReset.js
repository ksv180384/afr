// Commit the deletions and the version together. Other tabs can safely repeat the check.
export function applyPracticeReset(db, owner, version, stores, clear) {
  return new Promise((resolve, reject) => {
    const tx = db.transaction(['resets', ...stores], 'readwrite');
    let changed = false;
    const resets = tx.objectStore('resets');
    const previous = resets.get(owner);
    previous.onsuccess = () => {
      if ((previous.result ?? 0) >= version) return;
      clear(tx);
      resets.put(version, owner);
      changed = true;
    };
    tx.oncomplete = () => resolve(changed);
    tx.onabort = () => reject(tx.error ?? new Error('Не удалось очистить сохранённую практику на устройстве.'));
  });
}
