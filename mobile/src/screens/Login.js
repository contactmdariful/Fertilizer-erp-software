import { useState } from 'react';
import { Platform, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { loadMe, post, setToken } from '../api';
import { latin } from '../lib';
import { toast } from '../store';
import { C } from '../theme';
import { Button, Card, Icon, Input, Keyboard, T, Toast } from '../ui';

export default function Login() {
  const insets = useSafeAreaInsets();
  const [step, setStep] = useState('login'); // login | forgot | reset
  const [form, setForm] = useState({ mobile: '', password: '', code: '', password_confirmation: '' });
  const [busy, setBusy] = useState(false);
  const [show, setShow] = useState(false);
  const [error, setError] = useState('');
  const put = (key) => (value) => { setForm((f) => ({ ...f, [key]: value })); setError(''); };

  async function submit() {
    const mobile = latin(form.mobile.trim());
    if (!mobile) return setError('মোবাইল নম্বর দিন');
    setBusy(true);
    try {
      if (step === 'login') {
        if (!form.password) return setError('পাসওয়ার্ড দিন');
        const res = await post('login', { mobile, password: form.password, device: `${Platform.OS === 'ios' ? 'আইফোন' : 'অ্যান্ড্রয়েড'} অ্যাপ` }, { quiet: true });
        await setToken(res.token);
        await loadMe({ quiet: true });
      } else if (step === 'forgot') {
        await post('forgot', { mobile }, { quiet: true });
        setForm((f) => ({ ...f, password: '' }));
        setStep('reset');
        toast('নম্বরটি নিবন্ধিত থাকলে কোড পাঠানো হয়েছে');
      } else {
        await post('reset', { ...form, mobile, code: latin(form.code) }, { quiet: true });
        setStep('login');
        setForm((f) => ({ ...f, password: '', password_confirmation: '', code: '' }));
        toast('পাসওয়ার্ড বদলেছে। এবার লগইন করুন।');
      }
    } catch (e) {
      setError(e.message);
      if (!e.handled) console.warn(e);
    } finally {
      setBusy(false);
    }
  }

  const eye = <Button small kind="plain" title={show ? 'লুকান' : 'দেখুন'} onPress={() => setShow(!show)} />;
  return (
    <View style={{ flex: 1, backgroundColor: C.tealDark }}>
      <Keyboard>
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ flexGrow: 1, justifyContent: 'center', padding: 20, paddingTop: insets.top + 20 }}>
          <View style={{ alignItems: 'center', gap: 4, marginBottom: 20 }}>
            <View style={{ width: 76, height: 76, borderRadius: 22, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' }}>
              <Icon name="sack" size={44} color={C.teal} />
            </View>
            <T size={28} weight="700" color="#fff">সার খাতা</T>
            <T color="#BFE3E0">দোকানের বেচাকেনা ও হিসাব, হাতের মুঠোয়</T>
          </View>
          <Card style={{ padding: 18, gap: 12 }}>
            <T size={18} weight="700">{step === 'login' ? 'লগইন করুন' : step === 'forgot' ? 'পাসওয়ার্ড ভুলে গেছেন' : 'নতুন পাসওয়ার্ড দিন'}</T>
            <Input label="মোবাইল নম্বর" value={form.mobile} onChangeText={put('mobile')} keyboardType="phone-pad" autoComplete="tel" placeholder="01XXXXXXXXX" />
            {step === 'login' ? <Input label="পাসওয়ার্ড" value={form.password} onChangeText={put('password')} secureTextEntry={!show} autoCapitalize="none" right={eye} onSubmitEditing={submit} /> : null}
            {step === 'reset' ? (
              <>
                <Input label="SMS-এ পাওয়া কোড" value={form.code} onChangeText={put('code')} numeric />
                <Input label="নতুন পাসওয়ার্ড (8 অক্ষর বা বেশি)" value={form.password} onChangeText={put('password')} secureTextEntry={!show} autoCapitalize="none" right={eye} />
                <Input label="আবার লিখুন" value={form.password_confirmation} onChangeText={put('password_confirmation')} secureTextEntry={!show} autoCapitalize="none" />
              </>
            ) : null}
            {error ? <T color={C.red} weight="600">{error}</T> : null}
            <Button title={step === 'login' ? 'লগইন' : step === 'forgot' ? 'কোড পাঠান' : 'পাসওয়ার্ড বদলান'} busy={busy} onPress={submit} />
            <Button kind="soft" small title={step === 'login' ? 'পাসওয়ার্ড ভুলে গেছেন?' : 'লগইনে ফিরুন'} onPress={() => { setStep(step === 'login' ? 'forgot' : 'login'); setError(''); }} />
          </Card>
        </ScrollView>
      </Keyboard>
      <Toast />
    </View>
  );
}
