// A server list that loads more as you scroll, reloads on return and on pull.
import { useCallback, useImperativeHandle, useRef, useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { get } from './api';
import { C } from './theme';
import { Empty, Loading, Problem } from './ui';

export function PagedList({ path, params, render, empty, header, ref }) {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState('');
  const page = useRef({ now: 0, last: 1, busy: false, ticket: 0 });
  const key = JSON.stringify(params || {});

  const load = useCallback(async (reset) => {
    const p = page.current;
    if (reset) p.ticket++;
    else if (p.busy || p.now >= p.last) return;
    const mine = p.ticket;
    const next = reset ? 1 : p.now + 1;
    p.busy = true;
    setError('');
    try {
      const res = await get(path, { ...JSON.parse(key), page: next });
      if (mine !== p.ticket) return;
      p.now = res.current_page;
      p.last = res.last_page;
      setRows((old) => (reset || !old ? res.data : [...old, ...res.data]));
    } catch (e) {
      if (mine === p.ticket) setError(e.message);
    } finally {
      if (mine === p.ticket) p.busy = false;
    }
  }, [path, key]);

  useImperativeHandle(ref, () => ({ reload: () => load(true) }), [load]);
  useFocusEffect(useCallback(() => {
    const wait = setTimeout(() => load(true), 200); // lets typing in a search box settle
    return () => clearTimeout(wait);
  }, [load]));

  return (
    <FlatList
      data={rows || []}
      keyExtractor={(r, i) => `${r.id ?? i}-${i}`}
      renderItem={({ item }) => render(item)}
      contentContainerStyle={{ padding: 12, gap: 8, paddingBottom: 32 }}
      keyboardShouldPersistTaps="handled"
      ListHeaderComponent={<View style={{ gap: 8 }}>{header}{error ? <Problem error={error} retry={() => load(true)} /> : null}</View>}
      ListEmptyComponent={error ? null : rows === null ? <Loading /> : <Empty text={empty || 'কিছু নেই'} />}
      onEndReached={() => load(false)}
      onEndReachedThreshold={0.4}
      refreshControl={<RefreshControl refreshing={false} onRefresh={() => load(true)} colors={[C.teal]} />}
    />
  );
}
