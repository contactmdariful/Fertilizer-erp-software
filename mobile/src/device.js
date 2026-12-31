// Everything that touches the phone itself. The web branches exist only for previewing screens on a computer.
import { Platform } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import * as Sharing from 'expo-sharing';
import * as Print from 'expo-print';
import * as ImagePicker from 'expo-image-picker';
import { File, Paths } from 'expo-file-system';

const web = Platform.OS === 'web';

export const secret = {
  get: async (key) => (web ? localStorage.getItem(key) : SecureStore.getItemAsync(key)),
  set: async (key, value) => {
    if (web) return value ? localStorage.setItem(key, value) : localStorage.removeItem(key);
    return value ? SecureStore.setItemAsync(key, value) : SecureStore.deleteItemAsync(key);
  },
};

/** Small JSON files that survive closing the app (the half-made bill, the chosen warehouse). */
export const disk = {
  read(name) {
    try {
      if (web) return JSON.parse(localStorage.getItem(name) || 'null');
      const file = new File(Paths.document, `${name}.json`);
      return file.exists ? JSON.parse(file.textSync()) : null;
    } catch {
      return null;
    }
  },
  write(name, value) {
    try {
      if (web) return localStorage.setItem(name, JSON.stringify(value));
      const file = new File(Paths.document, `${name}.json`);
      if (!file.exists) file.create();
      file.write(JSON.stringify(value));
    } catch {
      // losing a draft is not worth interrupting a sale
    }
  },
};

const MIME = { pdf: 'application/pdf', xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', csv: 'text/csv', gz: 'application/gzip', zip: 'application/zip' };

/** Download a protected file and open the phone's share sheet (save, WhatsApp, print…). */
export async function saveAndShare(url, name, headers) {
  const safe = name.replace(/[\\/:*?"<>|]+/g, '-');
  const type = MIME[safe.split('.').pop()] || 'application/octet-stream';
  if (web) {
    const res = await fetch(url, { headers });
    if (!res.ok) throw new Error('download');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(await res.blob());
    a.download = safe;
    a.click();
    return;
  }
  const file = new File(Paths.cache, safe);
  if (file.exists) file.delete();
  await File.downloadFileAsync(url, file, { headers, idempotent: true });
  await Sharing.shareAsync(file.uri, { mimeType: type, dialogTitle: safe });
}

export const printHtml = (html) => {
  if (!web) return Print.printAsync({ html });
  const w = window.open('', '_blank');
  w?.document.write(html);
  w?.print();
};

export async function pickImage(camera) {
  if (camera) {
    const permission = await ImagePicker.requestCameraPermissionsAsync();
    if (!permission.granted) return null;
  }
  const open = camera ? ImagePicker.launchCameraAsync : ImagePicker.launchImageLibraryAsync;
  const result = await open({ mediaTypes: ['images'], quality: 0.5 });
  return result.canceled ? null : result.assets[0];
}

/** What FormData needs for a picked picture or file. */
export const upload = (asset) => (web ? asset.file : new File(asset.uri));

export async function pickCsv() {
  if (web) return null;
  const picked = await File.pickFileAsync({ mimeTypes: ['text/csv', 'text/comma-separated-values', 'text/plain'] });
  return picked?.canceled ? null : picked.result;
}
