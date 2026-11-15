// Prise de photo commune (justificatif, copie d'un courrier) : appareil photo, ou galerie sur le web et en secours
import * as ImagePicker from 'expo-image-picker';
import { Fichier } from './api';

/** Renvoie la photo choisie, null si l'utilisateur annule ; lève une erreur lisible si l'accès est refusé. */
export async function choisirPhoto(source: 'camera' | 'galerie', nomParDefaut = 'photo'): Promise<Fichier | null> {
  if (source === 'camera') {
    const droit = await ImagePicker.requestCameraPermissionsAsync();
    if (!droit.granted) throw new Error("L'accès à l'appareil photo a été refusé. Autorisez-le dans les réglages du téléphone, ou choisissez une photo existante.");
  }
  const options: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 0.6, allowsEditing: false };
  const r = source === 'camera' ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
  if (r.canceled || !r.assets?.length) return null;
  const a = r.assets[0];
  const type = a.mimeType ?? 'image/jpeg';
  return { uri: a.uri, nom: a.fileName ?? `${nomParDefaut}.${type.split('/')[1] ?? 'jpg'}`, type };
}
