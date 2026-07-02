<input type="hidden" name="return_url" value="{{ old('return_url', $returnUrl ?? request('return_url', request()->fullUrl())) }}">
